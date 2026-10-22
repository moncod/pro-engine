from __future__ import annotations

import base64
import io
import os
import zipfile
from datetime import UTC, datetime, timedelta
from uuid import uuid4

import pymupdf
from docx import Document
from fastapi.testclient import TestClient

from app.main import app

TOKEN = "worker-test-token-that-is-at-least-32-characters"
os.environ["DOCUMENT_WORKER_TOKEN"] = TOKEN
client = TestClient(app)


def job(content: bytes, media_type: str, filename: str) -> dict:
    now = datetime.now(UTC)
    return {
        "contract_version": "1",
        "job_id": str(uuid4()),
        "run_id": str(uuid4()),
        "workspace_id": str(uuid4()),
        "project_id": str(uuid4()),
        "source_version_id": str(uuid4()),
        "operation": "extract-source",
        "parser": "digital-pdf-docx",
        "parser_contract_version": "1",
        "idempotency_key": str(uuid4()),
        "lease_token": "lease-token-that-is-at-least-thirty-two-characters",
        "lease_expires_at": (now + timedelta(minutes=5)).isoformat(),
        "deadline_at": (now + timedelta(minutes=2)).isoformat(),
        "input": {"filename": filename, "media_type": media_type, "content_base64": base64.b64encode(content).decode()},
        "limits": {"max_bytes": 2_000_000, "max_pages": 20, "max_segments": 500, "max_docx_members": 500, "max_docx_expanded_bytes": 20_000_000},
    }


def test_pdf_keeps_physical_page_and_bbox() -> None:
    document = pymupdf.open()
    page = document.new_page()
    page.insert_text((72, 72), "Asset registration requirement")
    response = client.post("/v1/jobs/extract", json=job(document.tobytes(), "application/pdf", "tor.pdf"), headers={"X-Worker-Token": TOKEN})
    assert response.status_code == 200
    payload = response.json()
    assert payload["status"] == "ready"
    assert payload["segments"][0]["anchor"]["physical_page"] == 1
    assert len(payload["segments"][0]["anchor"]["bbox"]) == 4
    assert payload["ocr_used"] is False


def test_scan_only_pdf_is_flagged_without_ocr_claim() -> None:
    document = pymupdf.open()
    document.new_page()
    response = client.post("/v1/jobs/extract", json=job(document.tobytes(), "application/pdf", "scan.pdf"), headers={"X-Worker-Token": TOKEN})
    assert response.status_code == 200
    assert response.json()["status"] == "correction_required"
    assert response.json()["unreadable_units"][0]["reason"] == "no_readable_digital_text"


def test_docx_preserves_khmer_paragraph_and_table_anchors() -> None:
    document = Document()
    document.add_heading("បញ្ជីទ្រព្យសម្បត្តិ", level=1)
    table = document.add_table(rows=1, cols=2)
    table.cell(0, 0).text = "លេខកូដ"
    table.cell(0, 1).text = "ម្ចាស់"
    stream = io.BytesIO()
    document.save(stream)
    response = client.post("/v1/jobs/extract", json=job(stream.getvalue(), "application/vnd.openxmlformats-officedocument.wordprocessingml.document", "tor.docx"), headers={"X-Worker-Token": TOKEN})
    assert response.status_code == 200
    payload = response.json()
    assert any(segment["text"] == "បញ្ជីទ្រព្យសម្បត្តិ" for segment in payload["segments"])
    assert any(segment["kind"] == "table_cell" and "cell_index" in segment["anchor"] for segment in payload["segments"])
    assert all("page" not in segment["anchor"] for segment in payload["segments"] if segment["anchor_type"] == "docx")


def test_unsafe_or_malformed_docx_and_missing_auth_are_rejected() -> None:
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, "w") as archive:
        archive.writestr("[Content_Types].xml", "x")
        archive.writestr("word/document.xml", "x")
        archive.writestr("../escape", "bad")
    payload = job(stream.getvalue(), "application/vnd.openxmlformats-officedocument.wordprocessingml.document", "unsafe.docx")
    assert client.post("/v1/jobs/extract", json=payload).status_code == 401
    response = client.post("/v1/jobs/extract", json=payload, headers={"X-Worker-Token": TOKEN})
    assert response.status_code == 422
    assert "unsafe archive path" in response.json()["detail"]


def test_document_renderer_exports_bilingual_markdown_docx_and_pdf() -> None:
    now = datetime.now(UTC)
    payload = {
        "contract_version": "1", "job_id": str(uuid4()), "run_id": str(uuid4()),
        "workspace_id": str(uuid4()), "project_id": str(uuid4()), "idempotency_key": str(uuid4()),
        "lease_token": "render-lease-token-that-is-at-least-thirty-two-chars",
        "lease_expires_at": (now + timedelta(minutes=5)).isoformat(), "deadline_at": (now + timedelta(minutes=2)).isoformat(),
        "language": "km", "state": "approved", "title": "ប្រព័ន្ធចុះបញ្ជីទ្រព្យសម្បត្តិ",
        "snapshot_id": str(uuid4()), "snapshot_hash": "a" * 64, "template_version": "1.0.0",
        "source_version_ids": [str(uuid4())], "glossary": {"asset": "ទ្រព្យសម្បត្តិ"},
        "translation_review": ["ពាក្យបច្ចេកទេសត្រូវការអ្នកពិនិត្យ"], "unresolved_questions": [],
        "groups": [{"slug": f"group-{index}", "title": f"ក្រុមឯកសារ {index}", "sections": [{
            "heading": "តម្រូវការ", "body": "ប្រព័ន្ធត្រូវចុះបញ្ជីទ្រព្យសម្បត្តិ និងរក្សាលេខសម្គាល់វែង ABC-2026-000000000001។",
            "requirement_ids": ["FR-001"], "provenance": ["PDF page 1 bbox 72,60,240,75"], "provisional": index in (6, 7),
        }]} for index in range(1, 8)],
    }
    response = client.post("/v1/jobs/render-documents", json=payload, headers={"X-Worker-Token": TOKEN})
    assert response.status_code == 200, response.text
    artifacts = {item["format"]: base64.b64decode(item["content_base64"]) for item in response.json()["artifacts"]}
    assert set(artifacts) == {"md", "docx", "pdf"}
    assert "FR-001" in artifacts["md"].decode()
    rendered_docx = Document(io.BytesIO(artifacts["docx"]))
    paragraph_text = "\n".join(paragraph.text for paragraph in rendered_docx.paragraphs)
    assert "ប្រព័ន្ធ" in paragraph_text
    assert "PDF page 1 bbox 72,60,240,75" in paragraph_text
    assert not rendered_docx.tables
    assert "តម្រូវការ: FR-001" in paragraph_text
    requirement_body = next(
        paragraph
        for paragraph in rendered_docx.paragraphs
        if "ABC-2026-000000000001" in paragraph.text
    )
    assert requirement_body.paragraph_format.keep_with_next is True
    rendered_pdf = pymupdf.open(stream=artifacts["pdf"], filetype="pdf")
    assert 2 <= rendered_pdf.page_count <= 7
    assert all(len(content) > 1000 for content in artifacts.values())
