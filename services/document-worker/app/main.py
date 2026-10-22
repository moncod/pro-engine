from __future__ import annotations

import os
import secrets

from fastapi import FastAPI, Header, HTTPException

from .contracts import ExtractJob, ExtractResult, RenderJob, RenderResult
from .parser import DocumentRejected, extract
from .renderer import render

app = FastAPI(title="TOR2Build document worker", docs_url=None, redoc_url=None, openapi_url=None)


def secret(name: str) -> str:
    direct = os.environ.get(name, "")
    path = os.environ.get(f"{name}_FILE", "")
    if direct:
        return direct
    if path:
        with open(path, encoding="utf-8") as handle:
            return handle.readline().strip()
    return ""


@app.get("/health/live")
def live() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/v1/jobs/extract", response_model=ExtractResult)
def extract_document(job: ExtractJob, x_worker_token: str = Header(default="")) -> ExtractResult:
    expected = secret("DOCUMENT_WORKER_TOKEN")
    if len(expected) < 32 or not secrets.compare_digest(expected, x_worker_token):
        raise HTTPException(status_code=401, detail="Worker authentication failed.")
    try:
        return extract(job)
    except DocumentRejected as exc:
        raise HTTPException(status_code=422, detail=str(exc)) from exc


@app.post("/v1/jobs/render-documents", response_model=RenderResult)
def render_documents(job: RenderJob, x_worker_token: str = Header(default="")) -> RenderResult:
    expected = secret("DOCUMENT_WORKER_TOKEN")
    if len(expected) < 32 or not secrets.compare_digest(expected, x_worker_token):
        raise HTTPException(status_code=401, detail="Worker authentication failed.")
    return render(job)
