import io
import re
from datetime import datetime, timedelta

import cv2
import numpy as np
from pypdf import PdfReader


def parse_number(token: str):
    """Parse numbers in US (1,234.56 / 12.96) and VE/EU (1.234,56 / 12,96) formats."""
    s = (
        token.strip()
        .replace("$", "")
        .replace("Bs.", "")
        .replace("Bs", "")
        .replace("BS", "")
        .replace("%", "")
        .replace(" ", "")
    )
    if not s or not re.match(r"^-?[\d.,]+$", s):
        return None
    if "," in s and "." in s:
        if s.rfind(",") > s.rfind("."):
            s = s.replace(".", "").replace(",", ".")
        else:
            s = s.replace(",", "")
    elif "," in s:
        parts = s.split(",")
        if len(parts) == 2 and len(parts[1]) in (1, 2, 3, 4):
            s = s.replace(",", ".")
        else:
            s = s.replace(",", "")
    try:
        return float(s)
    except ValueError:
        return None


def parse_date_str(s: str):
    s = s.strip().replace("-", "/")
    for fmt in ("%d/%m/%Y", "%d/%m/%y", "%Y/%m/%d"):
        try:
            return datetime.strptime(s, fmt)
        except ValueError:
            continue
    return None


def preprocess_variants(img_bytes: bytes):
    arr = np.frombuffer(img_bytes, dtype=np.uint8)
    img = cv2.imdecode(arr, cv2.IMREAD_COLOR)
    if img is None:
        raise ValueError("No se pudo decodificar la imagen.")

    h, w = img.shape[:2]
    max_dim = 1800
    if max(h, w) > max_dim:
        scale = max_dim / float(max(h, w))
        img = cv2.resize(img, (int(w * scale), int(h * scale)), interpolation=cv2.INTER_AREA)

    lab = cv2.cvtColor(img, cv2.COLOR_BGR2LAB)
    l_ch, a_ch, b_ch = cv2.split(lab)
    clahe = cv2.createCLAHE(clipLimit=2.0, tileGridSize=(8, 8))
    l2 = clahe.apply(l_ch)
    enhanced = cv2.cvtColor(cv2.merge((l2, a_ch, b_ch)), cv2.COLOR_LAB2BGR)
    return img, enhanced


def group_boxes_into_rows(ocr_result):
    if not ocr_result:
        return []

    boxes = []
    for box, text, score in ocr_result:
        xs = [p[0] for p in box]
        ys = [p[1] for p in box]
        x1, x2 = min(xs), max(xs)
        y1, y2 = min(ys), max(ys)
        boxes.append({
            "x1": x1,
            "x2": x2,
            "y1": y1,
            "y2": y2,
            "cx": (x1 + x2) / 2.0,
            "cy": (y1 + y2) / 2.0,
            "h": max(1.0, y2 - y1),
            "text": text.strip(),
            "score": float(score),
        })

    heights = sorted(b["h"] for b in boxes)
    median_h = heights[len(heights) // 2] if heights else 20.0
    row_tol = max(10.0, median_h * 0.62)

    boxes.sort(key=lambda b: b["cy"])
    rows = []
    for b in boxes:
        placed = False
        for row in rows:
            row_cy = sum(x["cy"] for x in row) / len(row)
            if abs(b["cy"] - row_cy) <= row_tol:
                row.append(b)
                placed = True
                break
        if not placed:
            rows.append([b])

    for row in rows:
        row.sort(key=lambda b: b["x1"])
    rows.sort(key=lambda r: sum(x["cy"] for x in r) / len(r))
    return rows


def check_and_fix_math(q: float, p: float, tot: float):
    """Verify q * p == tot; recover single faded dot-matrix decimal point only when exact."""
    if abs(round(q * p, 2) - round(tot, 2)) <= 0.02:
        return q, p, tot, True, None
    if p >= 10 and abs(round(q * (p / 100.0), 2) - round(tot, 2)) <= 0.02:
        return q, round(p / 100.0, 4), tot, True, "decimal_recuperado_en_precio"
    if tot >= 10 and abs(round(q * p, 2) - round(tot / 100.0, 2)) <= 0.02:
        return q, p, round(tot / 100.0, 2), True, "decimal_recuperado_en_total"
    return q, p, tot, False, "revisar_calculo"


def detect_table_schema(header_line_upper: str):
    p_pos = header_line_upper.find("PRECIO")
    c_pos = header_line_upper.find("CANT")
    imp_pos = max(header_line_upper.find("% IMP"), header_line_upper.find("IVA"))
    has_imp_col = imp_pos != -1 and imp_pos > max(p_pos, c_pos)
    price_before_qty = p_pos != -1 and c_pos != -1 and p_pos < c_pos
    return {"price_before_qty": price_before_qty, "has_imp_col": has_imp_col}


def extract_from_rows(rows, source_mode: str):
    lines = [" ".join(b["text"] for b in r) for r in rows]
    full_text = "\n".join(lines)
    upper_text = full_text.upper()

    # 1. Support type
    support_type = "factura"
    if re.search(
        r"N\s*/\s*ENTREGA|NOTA\s+DE\s+ENTREGA|N\.\s*ENTREGA|NOTA\s+DE\s+REFERENCIA\s+NO\s+FISCAL",
        upper_text,
    ):
        support_type = "nota_entrega"
    elif re.search(r"\bTICKET\b|\bRECIBO\b", upper_text) and "FACTURA" not in upper_text:
        support_type = "ticket"

    # 2. Control & Invoice number
    control_number = None
    m_ctrl = re.search(r"N[°º]?\s*(?:DE\s+)?CONTROL\s*[:#.\-]?\s*([0-9A-Z\-]{5,24})", upper_text)
    if m_ctrl:
        control_number = m_ctrl.group(1).strip()

    invoice_number = None
    for pat in (
        r"(?:N\s*/\s*ENTREGA|NOTA\s+DE\s+ENTREGA)\s*[:#.\-]?\s*([A-Z0-9\-]{4,20})",
        r"FACTURA[\s\S]{0,40}?N[°º]\s*[:#.\-]?\s*([A-Z0-9\-]{4,20})",
        r"SERIE\s*[:.]?\s*\d+\s+(?:N[°º]\s*[:.]?\s*)?([0-9]{2}[A-Z]{1,4}[0-9]{4,12})",
        r"\bN[°º]\s*[:.]\s*([A-Z0-9\-]{5,20})\b",
    ):
        m_num = re.search(pat, upper_text)
        if m_num:
            invoice_number = m_num.group(1).strip()
            break

    # 3. Dates & credit terms
    issue_dt = None
    due_dt = None
    m_fecha = re.search(r"FECHA(?:\s+DE)?(?:\s+EMISI[OÓ]N)?\s*[:.]?\s*(\d{1,2}[/\-]\d{1,2}[/\-]\d{2,4})", upper_text)
    if m_fecha:
        issue_dt = parse_date_str(m_fecha.group(1))
    else:
        m_any_dt = re.search(r"\b(\d{2}/\d{2}/20\d{2})\b", upper_text)
        if m_any_dt:
            issue_dt = parse_date_str(m_any_dt.group(1))

    m_vence = re.search(r"VENCE(?:MIENTO)?\s*[:.]?\s*(\d{1,2}[/\-]\d{1,2}[/\-]\d{2,4})", upper_text)
    if m_vence:
        due_dt = parse_date_str(m_vence.group(1))

    credit_days = None
    m_cred = re.search(r"(?:PAGO\s+A|CR[EÉ]DITO\s*(?:DE|A|\-)?)\s*(\d{1,3})\s*D[IÍ]AS", upper_text)
    if m_cred:
        credit_days = int(m_cred.group(1))
        if issue_dt:
            due_dt = issue_dt + timedelta(days=credit_days)

    # 4. RIFs, Phones, explicit BCV rate
    rifs = sorted(set(re.findall(r"\b[JVEGP]-?\d{1,2}\.?\d{3}\.?\d{3}(?:-\d)?\b|\b[JVEGP]-?\d{7,9}-?\d?\b", upper_text)))
    raw_phones = re.findall(r"\b0?(?:412|414|416|424|426|2\d{2})[\s.\-]?\d{3}[\s.\-]?\d{2}[\s.\-]?\d{2}\b", upper_text)
    phones = sorted(set(re.sub(r"\D", "", p) for p in raw_phones))

    bcv_mentioned = None
    for pat_bcv in (
        r"1\s*\$\s*POR\s*BS\.?\s*([\d.,]+)",
        r"TASA\s*(?:DEL\s*)?BCV\s*[:=]\s*([\d.,]+)",
    ):
        m_bcv = re.search(pat_bcv, upper_text)
        if m_bcv:
            bcv_mentioned = parse_number(m_bcv.group(1))
            break

    # 5. Currency
    currency = "USD" if re.search(r"\bUSD\b|\bD[OÓ]LARES\b|\$|DIVISA", upper_text) else "VES"

    # 6. Table boundaries & schema
    header_idx = -1
    footer_idx = len(rows)
    numeric_zone_min_x = 0.0
    schema = {"price_before_qty": False, "has_imp_col": False}

    for i, line in enumerate(lines):
        u = line.upper()
        if header_idx == -1 and (
            ("DESCRIPC" in u and ("CANT" in u or "PRECIO" in u or "TOTAL" in u))
            or (("CODIGO" in u or "CÓD" in u) and ("CANT" in u or "PRECIO" in u))
        ):
            header_idx = i
            schema = detect_table_schema(u)
            for b in rows[i]:
                bu = b["text"].upper()
                if "PRECIO" in bu or "CANT" in bu:
                    numeric_zone_min_x = max(0.0, b["x1"] - 45.0)
                    break
        elif header_idx != -1 and i > header_idx and re.search(
            r"\bSUB\s*TOTAL\b|\bDESCUENTO\b|\bTOTAL\s+NETO\b|\bTOTAL\s+IVA\b|\bTOTAL\s+A\s+PAGAR\b|\bTOTAL\s+ART[IÍ]CULOS\b",
            u,
        ):
            footer_idx = i
            break

    # 7. Footer totals (skip secondary Bs legal-note lines when primary currency is USD)
    subtotal_doc = None
    total_iva_doc = None
    total_neto_doc = None
    search_footer = lines[max(0, footer_idx):] if header_idx != -1 else lines
    for line in search_footer:
        u = line.upper().strip()
        if currency == "USD" and ("BI:" in u and "BS" in u):
            continue
        nums = [parse_number(t) for t in re.findall(r"[\d.,]+", line)]
        nums = [n for n in nums if n is not None]
        if not nums:
            continue
        if ("SUB TOTAL" in u or "SUBTOTAL" in u or "BASE IMPONIBLE" in u) and subtotal_doc is None:
            subtotal_doc = nums[-1]
        elif (re.match(r"^(?:TOTAL\s+)?IVA\b", u) or "TOTAL IVA" in u) and "LIVA" not in u and total_iva_doc is None:
            total_iva_doc = nums[-1]
        elif ("TOTAL NETO" in u or "TOTAL A PAGAR" in u or "TOTAL GENERAL" in u) and total_neto_doc is None:
            total_neto_doc = nums[-1]

    # 8. Line items
    items = []
    if header_idx != -1:
        for r_idx in range(header_idx + 1, footer_idx):
            row = rows[r_idx]
            line = lines[r_idx]
            if not line.strip():
                continue

            numeric_tokens = []
            for idx, b in enumerate(row):
                if numeric_zone_min_x > 0 and b["cx"] < numeric_zone_min_x:
                    continue
                for p_idx, p in enumerate(b["text"].split()):
                    val = parse_number(p)
                    if val is not None:
                        numeric_tokens.append((idx, p_idx, p, val, b["x1"]))

            qty = unit_cost = line_total = tax_rate = None
            math_ok = False
            warning = None
            used_token_count = 0
            used_box_start = len(row)

            if schema["price_before_qty"] and schema["has_imp_col"] and len(numeric_tokens) >= 4:
                t_price, t_qty, t_tot, t_imp = numeric_tokens[-4:]
                p, q, tot, imp = t_price[3], t_qty[3], t_tot[3], t_imp[3]
                if q > 0 and p > 0 and tot > 0 and imp in (0.0, 8.0, 16.0, 31.0):
                    q, p, tot, math_ok, warning = check_and_fix_math(q, p, tot)
                    qty, unit_cost, line_total, tax_rate = q, p, tot, imp
                    used_box_start = t_price[0]
                    used_token_count = 4
            elif len(numeric_tokens) >= 3:
                t_qty, t_price, t_tot = numeric_tokens[-3], numeric_tokens[-2], numeric_tokens[-1]
                q, p, tot = t_qty[3], t_price[3], t_tot[3]
                if schema["price_before_qty"]:
                    p, q = q, p
                if q > 0 and p > 0 and tot > 0:
                    q, p, tot, math_ok, warning = check_and_fix_math(q, p, tot)
                    qty, unit_cost, line_total = q, p, tot
                    used_box_start = t_qty[0]
                    used_token_count = 3

            if qty is None:
                continue

            if len(row) == 1 and used_token_count > 0:
                tokens = row[0]["text"].split()
                left_joined = " ".join(tokens[:-used_token_count]).strip()
            else:
                left_joined = " ".join(b["text"] for b in row[:used_box_start]).strip()

            supplier_code = None
            description = left_joined
            m_code = re.match(r"^([0-9A-Z]{2,10})\s+(.+)$", left_joined)
            if m_code and re.search(r"\d", m_code.group(1)):
                supplier_code = m_code.group(1)
                description = m_code.group(2).strip()

            exempt = bool(re.search(r"\(E\)|EXENTO", description.upper()))
            if tax_rate is None:
                tax_rate = 0.0 if (exempt or total_iva_doc == 0.0) else None

            pack_hint = None
            m_pack = re.search(r"(?:X\s*(\d+)(?:\s*UND)?|(\d+)\s*UND\b|\b(\d+)U\b)", description.upper())
            if m_pack:
                pack_hint = int(m_pack.group(1) or m_pack.group(2) or m_pack.group(3))

            items.append({
                "supplier_code": supplier_code,
                "description": description,
                "quantity": qty,
                "unit_cost": unit_cost,
                "line_total": line_total,
                "tax_rate": tax_rate,
                "pack_size_hint": pack_hint,
                "math_ok": math_ok,
                "warning": warning,
            })
    else:
        for line in lines:
            m_slip = re.match(r"^\s*(\d{2,8})\s+([A-Z0-9][A-Z0-9\s.,/\-]{4,60}?)\s+(\d+(?:[.,]\d+)?)\s*$", line.upper())
            if m_slip and "TOTAL" not in m_slip.group(2) and "DIRECCION" not in m_slip.group(2):
                items.append({
                    "supplier_code": m_slip.group(1),
                    "description": m_slip.group(2).strip(),
                    "quantity": parse_number(m_slip.group(3)),
                    "unit_cost": None,
                    "line_total": None,
                    "tax_rate": None,
                    "pack_size_hint": None,
                    "math_ok": False,
                    "warning": "nota_sin_precios_unitarios",
                })

    priced_items = [it for it in items if it["line_total"] is not None]
    items_sum = round(sum(it["line_total"] for it in priced_items), 2) if priced_items else None
    iva_calc = (
        round(sum(round(it["line_total"] * (it["tax_rate"] or 0.0) / 100.0, 2) for it in priced_items), 2)
        if priced_items
        else None
    )
    grand_calc = round(items_sum + (iva_calc or 0.0), 2) if items_sum is not None else None
    doc_total_ref = total_neto_doc if total_neto_doc is not None else subtotal_doc
    totals_match = grand_calc is not None and doc_total_ref is not None and abs(grand_calc - doc_total_ref) <= 0.02

    return {
        "source_mode": source_mode,
        "support_type": support_type,
        "invoice_number": invoice_number,
        "control_number": control_number,
        "date": issue_dt.strftime("%Y-%m-%d") if issue_dt else None,
        "due_date": due_dt.strftime("%Y-%m-%d") if due_dt else None,
        "credit_days_detected": credit_days,
        "currency": currency,
        "bcv_mentioned": bcv_mentioned,
        "rifs_detected": rifs,
        "phones_detected": phones,
        "subtotal_doc": subtotal_doc,
        "total_iva_doc": total_iva_doc,
        "total_neto_doc": total_neto_doc,
        "items_subtotal_calc": items_sum,
        "items_iva_calc": iva_calc,
        "items_total_calc": grand_calc,
        "totals_match": totals_match,
        "items_count": len(items),
        "items_math_ok": sum(1 for it in items if it["math_ok"]),
        "items": items,
    }


def extract_from_pdf_bytes(raw_bytes: bytes):
    reader = PdfReader(io.BytesIO(raw_bytes))
    text = "\n".join((page.extract_text() or "") for page in reader.pages)
    rows = [[{"x1": 0, "cx": 9999, "text": ln.strip()}] for ln in text.splitlines() if ln.strip()]
    return extract_from_rows(rows, "pdf_text_level0")


def extract_from_image_bytes(raw_bytes: bytes, ocr_engine):
    img_raw, img_clahe = preprocess_variants(raw_bytes)
    try:
        res_clahe, _ = ocr_engine(img_clahe)
        parsed = extract_from_rows(group_boxes_into_rows(res_clahe), "rapidocr_clahe")
        if not parsed["totals_match"] and parsed["items_math_ok"] < parsed["items_count"]:
            res_raw, _ = ocr_engine(img_raw)
            parsed_raw = extract_from_rows(group_boxes_into_rows(res_raw), "rapidocr_raw")
            if (parsed_raw["totals_match"], parsed_raw["items_math_ok"], parsed_raw["items_count"]) > (
                parsed["totals_match"],
                parsed["items_math_ok"],
                parsed["items_count"],
            ):
                parsed = parsed_raw
        return parsed
    finally:
        del img_raw, img_clahe
