"""Jalanin service OCR lokal khusus di 127.0.0.1."""

import os
import uvicorn
from dotenv import load_dotenv

load_dotenv()

if __name__ == "__main__":
    uvicorn.run(
        "app:app",
        host=os.getenv("OCR_HOST", "127.0.0.1"),
        port=int(os.getenv("OCR_PORT", "8001")),
        reload=False,
        log_level="info",
    )
