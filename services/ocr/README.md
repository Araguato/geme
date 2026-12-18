# GEME Stateless OCR Service (`geme-ocr`)

Microservicio **100 % local y sin estado (*stateless*)** para lectura de facturas y notas de entrega de proveedores en GEME:

- **Nivel 0 (PDF de texto digital, ej. Imprentas Digitales SENIAT):** `pypdf` (`~0,17 s`, `~70 MB` RAM).
- **Nivel 1A (Fotos de celular, papel matricial o térmico):** `OpenCV` + `RapidOCR (PP-OCRv4 ONNX)` (`~8–14 s`, `~115–125 MB` RAM).
- **Privacidad multi-cliente:** Sin base de datos, sin escritura a disco, sin caché y sin contenido en logs. Procesa **1 documento a la vez** (`--workers 1` + lock) y libera la memoria al instante.

## Despliegue seguro en CapRover (VPS 8 GB RAM sin GPU)

1. Crea una app nueva llamada **`geme-ocr`** en CapRover (**NO** habilites HTTPS ni dominio público; déjala solo en la red interna).
2. En **App Configs → Environmental Variables**:
   - `OCR_INTERNAL_TOKEN`: genera un secreto largo aleatorio (ej. 48 caracteres).
   - `OCR_MAX_UPLOAD_MB`: `12`
3. En **App Configs → Service Update Override** (techo duro de recursos para blindar el TPV y MySQL):
   ```yaml
   TaskTemplate:
     Resources:
       Limits:
         MemoryBytes: 1073741824
         NanoCPUs: 1000000000
   ```
   *(1 GB RAM máximo y 1 vCPU máximo).*
4. En **HTTP Settings**, pon **Container HTTP Port** = `8000`.
5. Despliega esta carpeta (`services/ocr/`) en `geme-ocr`.
6. En cada instancia de **GEME** en CapRover, añade estas variables de entorno:
   ```env
   INVOICE_OCR_URL=http://srv-captain--geme-ocr:8000
   INVOICE_OCR_TOKEN=<el-mismo-OCR_INTERNAL_TOKEN>
   INVOICE_OCR_TIMEOUT=30
   ```
