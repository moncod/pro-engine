# Document worker

Restricted FastAPI worker for digital PDF/DOCX extraction and project-document
rendering. It accepts only the
authenticated versioned JSON contract, applies byte/page/archive/member/segment limits,
does not fetch external resources, and never consumes Laravel serialized queue payloads.

Document rendering produces Markdown, DOCX, and PDF. The PDF is converted from the
same DOCX through LibreOffice so Khmer shaping and pagination remain consistent. The
worker bundles the OFL-licensed Noto Sans Khmer font and supplies it through a private
Fontconfig configuration. Production images set `TOR2BUILD_SOFFICE_PATH=/usr/bin/soffice`;
local macOS development can point it to
`/Applications/LibreOffice.app/Contents/MacOS/soffice`.

```sh
python3 -m venv .venv
.venv/bin/python -m pip install -r requirements.lock
DOCUMENT_WORKER_TOKEN='at-least-32-random-characters' \
TOR2BUILD_SOFFICE_PATH='/Applications/LibreOffice.app/Contents/MacOS/soffice' \
  .venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8101
TOR2BUILD_SOFFICE_PATH='/Applications/LibreOffice.app/Contents/MacOS/soffice' .venv/bin/pytest
```

OCR is intentionally disabled. Pages without digital text return
`correction_required` and `ocr_used: false`.
