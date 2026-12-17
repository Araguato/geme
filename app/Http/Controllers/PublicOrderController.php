<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Order;
use App\Models\Party;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\CustomerIdentity;
use App\Services\ExchangeRateService;
use App\Services\PreorderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Pedidos desde la web sin cuenta. El carrito de la sesión solo guarda producto y cantidad:
 * nombre, precio e impuesto se leen siempre de la base de datos.
 */
class PublicOrderController extends Controller
{
    private const MAX_LINES = 50;
    private const MAX_QUANTITY = 999;

    public function index(Request $request)
    {
        $search = trim((string) $request->query('search'));
        $categoryId = $request->query('category_id');

        $products = Product::sellable()
            ->publicCatalog()
            ->where('price', '>', 0)
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($search !== '', fn ($q) => $q->searchTerm($search))
            ->with(['category', 'mainImage', 'parent.mainImage', 'stockItems'])
            ->orderBy('name')
            ->paginate(24)
            ->withQueryString();

        $categories = Category::where('is_active', true)
            ->where('show_in_catalog', true)
            ->orderBy('name')
            ->get();
        $bcvRate = ExchangeRateService::getRateForDate(now());

        return view('public_order.index', compact('products', 'categories', 'categoryId', 'search', 'bcvRate'));
    }

    public function addToCart(Request $request)
    {
        $data = $request->validate([
            'product_id' => 'required|integer',
            'quantity' => 'required|numeric|min:0.001|max:' . self::MAX_QUANTITY,
        ]);

        $product = Product::sellable()->publicCatalog()->where('price', '>', 0)->find($data['product_id']);
        if (!$product) {
            return redirect()->route('public.order.index')->with('error', 'Ese producto no está disponible.');
        }

        $cart = session('cart', []);
        if (!isset($cart[$product->id]) && count($cart) >= self::MAX_LINES) {
            return redirect()->route('public.cart')->with('error', 'El pedido admite hasta ' . self::MAX_LINES . ' productos.');
        }

        try {
            PreorderService::assertAvailable($product, (float) $data['quantity']);
        } catch (ValidationException $e) {
            return redirect()->route('public.cart')->with('error', collect($e->errors())->flatten()->first());
        }

        $cart[$product->id] = ['product_id' => $product->id, 'quantity' => (float) $data['quantity']];
        session(['cart' => $cart]);

        return redirect()->route('public.cart')->with('success', 'Producto agregado al pedido.');
    }

    public function cart()
    {
        return view('public_order.cart', ['lines' => $this->cartLines()]);
    }

    public function removeFromCart(Request $request)
    {
        $data = $request->validate(['product_id' => 'required|integer']);
        $cart = session('cart', []);
        unset($cart[$data['product_id']]);
        session(['cart' => $cart]);

        return redirect()->route('public.cart')->with('success', 'Producto quitado del pedido.');
    }

    public function checkout()
    {
        $lines = $this->cartLines();
        if (!$lines) {
            return redirect()->route('public.order.index')->with('error', 'Tu pedido está vacío.');
        }

        return view('public_order.checkout', ['lines' => $lines, 'turnstile' => $this->turnstileSiteKey()]);
    }

    public function store(Request $request)
    {
        // Campo trampa: las personas no lo ven; si llega relleno es un envío automático
        if (filled($request->input('website'))) {
            return redirect()->route('catalog.index');
        }

        $data = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_document' => 'required|string|max:20',
            'customer_phone' => 'required|string|max:30',
            'customer_email' => 'nullable|email|max:255',
            'delivery_method' => 'required|in:pickup,delivery',
            'address' => 'nullable|required_if:delivery_method,delivery|string|max:255',
            'city' => 'nullable|string|max:100',
            'due_date' => 'nullable|date|after_or_equal:today',
            'instructions' => 'nullable|string|max:1000',
            'submit' => 'nullable|in:pedido,presupuesto',
            'privacy' => 'accepted',
            'marketing_opt_in' => 'nullable|boolean',
        ], [
            'address.required_if' => 'Escribe la dirección de entrega.',
            'due_date.after_or_equal' => 'La fecha deseada no puede ser anterior a hoy.',
            'privacy.accepted' => 'Para enviar el pedido debes aceptar la política de privacidad.',
        ]);

        $document = CustomerIdentity::document($data['customer_document']);
        if (!$document) {
            throw ValidationException::withMessages(['customer_document' => 'Escribe una cédula o RIF válido, por ejemplo V12345678.']);
        }
        if (!CustomerIdentity::phone($data['customer_phone'])) {
            throw ValidationException::withMessages(['customer_phone' => 'Escribe el número completo, por ejemplo 0414 1234567.']);
        }

        $this->validateTurnstile($request);

        $lines = $this->cartLines();
        if (!$lines) {
            return redirect()->route('public.order.index')->with('error', 'Tu pedido está vacío.');
        }
        foreach ($lines as $line) {
            PreorderService::assertAvailable($line['product'], $line['quantity']);
        }

        if ($data['delivery_method'] === 'pickup') {
            $data['address'] = null;
            $data['city'] = null;
        }
        $data['customer_document'] = $document;
        // Presupuesto: misma pantalla, sin compromiso de compra. El personal lo convierte en pedido.
        $data['is_presupuesto'] = ($data['submit'] ?? 'pedido') === 'presupuesto';

        $order = PreorderService::create($data, array_map(fn ($l) => collect($l)->except('product')->all(), $lines), 'online');

        // Un cliente con cuenta ya está identificado: el pedido va a su ficha desde el principio
        if ($request->user() && !$request->user()->isStaff()) {
            $this->linkAccountCustomer($order, $request->user());
        }

        session()->forget('cart');
        session(['last_order' => [
            'number' => $order->order_number,
            'name' => $order->customer_name,
            'total' => (float) $order->total,
            'is_presupuesto' => $order->is_presupuesto,
        ]]);

        return redirect()->route('public.order.success');
    }

    public function success()
    {
        // Solo muestra el pedido recién enviado desde esta misma sesión
        $order = session('last_order');
        if (!$order) {
            return redirect()->route('public.order.index');
        }

        $number = Setting::get('business_whatsapp');
        $whatsappUrl = $number
            ? 'https://wa.me/' . $number . '?text=' . rawurlencode(
                "Hola, soy {$order['name']}. Envié el pedido {$order['number']} por $ " . number_format($order['total'], 2) . '.')
            : null;

        return view('public_order.success', compact('order', 'whatsappUrl'));
    }

    /**
     * Ficha del cliente con cuenta: se busca por el correo de la cuenta y se crea si no existe.
     * Si aceptó promociones al registrarse, ese consentimiento se copia a la ficha.
     */
    private function linkAccountCustomer(Order $order, User $user): void
    {
        $email = strtolower(trim((string) $user->email));
        $party = Party::customers()->whereRaw('LOWER(email) = ?', [$email])->first()
            ?? Party::create([
                'type' => 'customer',
                'name' => $order->customer_name,
                'email' => $email,
                'phone' => $order->customer_phone,
                'document_type' => CustomerIdentity::documentType($order->customer_document),
                'document_number' => $order->customer_document,
                'notes' => 'Creado automáticamente desde la tienda en línea.',
                'is_active' => true,
            ]);

        if (!$party->phone) {
            $party->update(['phone' => $order->customer_phone]);
        }
        if ($user->marketing_opt_in && !$party->marketing_opt_in) {
            $party->setMarketingConsent(true, 'registro_web');
        }

        $order->update(['customer_party_id' => $party->id]);
    }

    /** Líneas del carrito con precios actuales; descarta lo que ya no está a la venta. */
    private function cartLines(): array
    {
        $cart = session('cart', []);
        if (!$cart) {
            return [];
        }

        $products = Product::sellable()->publicCatalog()->where('price', '>', 0)->whereIn('id', array_keys($cart))->get()->keyBy('id');
        $lines = [];

        foreach ($cart as $id => $item) {
            $product = $products->get($id);
            $quantity = min((float) ($item['quantity'] ?? 0), self::MAX_QUANTITY);
            if (!$product || $quantity <= 0) {
                unset($cart[$id]);
                continue;
            }
            $lines[] = PreorderService::line($product, $quantity, (float) $product->price) + ['product' => $product];
        }

        session(['cart' => $cart]);

        return $lines;
    }

    /** La verificación anti-robots solo se exige si Turnstile está configurado. */
    private function turnstileSiteKey(): ?string
    {
        if (app()->environment('local') || !config('services.turnstile.secret')) {
            return null;
        }

        return config('services.turnstile.site_key') ?: null;
    }

    private function validateTurnstile(Request $request): void
    {
        if (!$this->turnstileSiteKey()) {
            return;
        }

        $token = $request->input('cf-turnstile-response');
        $ok = $token && Http::asForm()->timeout(10)
            ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'secret' => config('services.turnstile.secret'),
                'response' => $token,
                'remoteip' => $request->ip(),
            ])->json('success');

        if (!$ok) {
            throw ValidationException::withMessages(['turnstile' => 'Completa la verificación de seguridad e intenta de nuevo.']);
        }
    }
}
