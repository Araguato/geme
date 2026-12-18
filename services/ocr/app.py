import hmac
import logging
import os
import threading
import time
from typing import Optional

from fastapi import FastAPI, File, Header, HTTPException, UploadFile
from rapidocr_onnxruntime import RapidOCR

from parser import extract_from_image_bytes, extract_from_pdf_bytes

logging.basicConfig(level=logging.INFO, format="%(asctime)s %(levelname)s %(message)s")
logger = logging.getLogger("geme-ocr")

MAX_UPLOAD_BYTES = int(os.getenv("OCR_MAX_UPLOAD_MB", "12")) * 1024 * 1024
INTERNAL_TOKEN = os.getenv("OCR_INTERNAL_TOKEN", "").strip()

app = FastAPI(title="GEME Stateless OCR Service", docs_url=None, redoc_url=None, openapi_url=None)

# Single-document lock: guarantees strict concurrency=1 so RAM stays bounded and
# no two tenants' documents ever coexist in memory.
_ocr_lock = threading.Lock()
_ocr_engine: Optional[RapidOCR] = None


def get_ocr_engine() -> RapidOCR:
    global _ocr_engine
    if _ocr_engine is None:
        _ocr_engine = RapidOCR(use_cls=False)
    return _ocr_engine


def verify_token(authorization: Optional[str]) -> None:
    if not INTERNAL_TOKEN:
        return
    if not authorization or not authorization.startswith("Bearer "):
        raise HTTPException(status_code=401, detail="Falta token de autorización interno.")
    provided = authorization[7:].strip()
    if not hmac.compare_digest(provided, INTERNAL_TOKEN):
        raise HTTPException(status_code=403, detail="Token interno inválido.")


@app.get("/health")
def health():
    return {"status": "ok", "engine": "rapidocr-onnx+pypdf", "stateless": True}


@app.post("/extract")
async def extract_invoice_endpoint(
    file: UploadFile = File(...),
    authorization: Optional[str] = Header(default=None),
    x_tenant_id: Optional[str] = Header(default=None),
):
    verify_token(authorization)

    raw_bytes = await file.read(MAX_UPLOAD_BYTES + 1)
    if not raw_bytes:
        raise HTTPException(status_code=422, detail="Archivo vacío.")
    if len(raw_bytes) > MAX_UPLOAD_BYTES:
        raise HTTPException(status_code=413, detail="El archivo supera el tamaño máximo permitido.")

    filename = (file.filename or "").lower()
    content_type = (file.content_type or "").lower()
    is_pdf = filename.endswith(".pdf") or content_type == "application/pdf" or raw_bytes[:4] == b"%PDF"

    t0 = time.perf_counter()
    try:
        if is_pdf:
            extracted = extract_from_pdf_bytes(raw_bytes)
        else:
            with _ocr_lock:
                engine = get_ocr_engine()
                extracted = extract_from_image_bytes(raw_bytes, engine)
    except ValueError as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc
    except Exception as exc:
        logger.warning("Extraction failed tenant=%s error=%s", x_tenant_id or "-", type(exc).__name__)
        raise HTTPException(status_code=500, detail="No se pudo procesar el documento.") from exc
    finally:
        # Explicitly drop document bytes from memory; never write to disk or log contents.
        del raw_bytes
        await file.close()

    elapsed_ms = int(round((time.perf_counter() - t0) * 1000))
    # Audit metadata only — never log invoice content, amounts, or supplier details.
    logger.info(
        "extract ok tenant=%s mode=%s items=%d elapsed_ms=%d",
        x_tenant_id or "-",
        extracted.get("source_mode"),
        extracted.get("items_count", 0),
        elapsed_ms,
    )

    return {
        "driver": "local_ocr",
        "elapsed_ms": elapsed_ms,
        "extracted": extracted,
    }
