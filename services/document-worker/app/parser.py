from __future__ import annotations

import base64
import binascii
import io
import posixpath
import zipfile
from datetime import UTC, datetime
from typing import Any

import pymupdf
from docx import Document
from docx.table import Table
from docx.text.paragraph import Paragraph

from .contracts import ExtractJob, ExtractResult, Segment


class DocumentRejected(ValueError):
    pass


def decode_content(job: ExtractJob) -> bytes:
    try:
        content = base64.b64decode(job.input.content_base64, validate=True)
    except binascii.Error as exc:
        raise DocumentRejected("Document content is not valid base64.") from exc
    if len(content) > job.limits.max_bytes:
        raise DocumentRejected("Document exceeds the configured byte limit.")
    if datetime.now(UTC) >= job.lease_expires_at:
        raise DocumentRejected("Job lease has expired.")
    if datetime.now(UTC) >= job.deadline_at:
        raise DocumentRejected("Job deadline has expired.")
    return content


def validate_docx_zip(content: bytes, job: ExtractJob) -> None:
    try:
        archive = zipfile.ZipFile(io.BytesIO(content))
        members = archive.infolist()
    except (zipfile.BadZipFile, OSError) as exc:
        raise DocumentRejected("DOCX archive is malformed.") from exc
    if len(members) > job.limits.max_docx_members:
        raise DocumentRejected("DOCX contains too many archive members.")
    expanded = 0
    names: set[str] = set()
    for member in members:
        normalized = posixpath.normpath(member.filename.replace("\\", "/"))
        if normalized.startswith("../") or normalized.startswith("/"):
            raise DocumentRejected("DOCX contains an unsafe archive path.")
        expanded += member.file_size
        if expanded > job.limits.max_docx_expanded_bytes:
            raise DocumentRejected("DOCX expanded size exceeds the configured limit.")
        names.add(normalized)
    if "[Content_Types].xml" not in names or "word/document.xml" not in names:
        raise DocumentRejected("Archive is not a valid DOCX document.")


def parse_pdf(content: bytes, job: ExtractJob) -> tuple[list[Segment], list[dict[str, Any]], list[str]]:
    try:
        document = pymupdf.open(stream=content, filetype="pdf")
    except Exception as exc:
        raise DocumentRejected("PDF parser rejected the document.") from exc
    if document.needs_pass:
        raise DocumentRejected("Password-protected PDF files are not supported.")
    if document.page_count > job.limits.max_pages:
        raise DocumentRejected("PDF exceeds the configured page limit.")

    segments: list[Segment] = []
    unreadable: list[dict[str, Any]] = []
    warnings: list[str] = []
    position = 0
    for page_index, page in enumerate(document):
        readable_chars = 0
        for block in page.get_text("blocks", sort=True):
            text = str(block[4]).strip()
            if not text:
                continue
            readable_chars += len(text)
            position += 1
            segments.append(
                Segment(
                    position=position,
                    kind="paragraph",
                    text=text,
                    anchor_type="pdf",
                    anchor={"page_index": page_index, "physical_page": page_index + 1, "bbox": [round(float(v), 2) for v in block[:4]]},
                )
            )
        try:
            tables = page.find_tables().tables
        except Exception:
            tables = []
            warnings.append(f"Table detection was ambiguous on physical page {page_index + 1}.")
        for table_index, table in enumerate(tables):
            rows = table.extract()
            position += 1
            segments.append(
                Segment(
                    position=position,
                    kind="table",
                    text="\n".join(" | ".join(cell or "" for cell in row) for row in rows),
                    anchor_type="pdf",
                    anchor={"page_index": page_index, "physical_page": page_index + 1, "table_index": table_index, "bbox": [round(float(v), 2) for v in table.bbox]},
                    structured_data={"rows": rows},
                )
            )
        if readable_chars < 5:
            unreadable.append({"page_index": page_index, "physical_page": page_index + 1, "reason": "no_readable_digital_text"})

    if len(segments) > job.limits.max_segments:
        raise DocumentRejected("Extraction exceeds the configured segment limit.")
    return segments, unreadable, warnings


def parse_docx(content: bytes, job: ExtractJob) -> tuple[list[Segment], list[dict[str, Any]], list[str]]:
    validate_docx_zip(content, job)
    try:
        document = Document(io.BytesIO(content))
    except Exception as exc:
        raise DocumentRejected("DOCX parser rejected the document.") from exc

    segments: list[Segment] = []
    position = 0
    paragraph_index = 0
    table_index = 0
    for item in document.iter_inner_content():
        if isinstance(item, Paragraph):
            text = item.text.strip()
            current_index = paragraph_index
            paragraph_index += 1
            if not text:
                continue
            position += 1
            para_id = item._p.get("{http://schemas.microsoft.com/office/word/2010/wordml}paraId")
            anchor: dict[str, Any] = {"paragraph_index": current_index}
            if para_id:
                anchor["paragraph_id"] = para_id
            segments.append(Segment(position=position, kind="heading" if item.style and item.style.name.startswith("Heading") else "paragraph", text=text, anchor_type="docx", anchor=anchor))
        elif isinstance(item, Table):
            rows = [[cell.text for cell in row.cells] for row in item.rows]
            position += 1
            segments.append(Segment(position=position, kind="table", text="\n".join(" | ".join(row) for row in rows), anchor_type="docx", anchor={"table_index": table_index}, structured_data={"rows": rows}, layout_ambiguous=any(row.grid_cols_before or row.grid_cols_after for row in item.rows)))
            for row_index, row in enumerate(item.rows):
                for cell_index, cell in enumerate(row.cells):
                    if not cell.text.strip():
                        continue
                    position += 1
                    segments.append(Segment(position=position, kind="table_cell", text=cell.text.strip(), anchor_type="docx", anchor={"table_index": table_index, "row_index": row_index, "cell_index": cell_index}))
            table_index += 1

    if len(segments) > job.limits.max_segments:
        raise DocumentRejected("Extraction exceeds the configured segment limit.")
    unreadable = [] if segments else [{"document": True, "reason": "no_readable_digital_text"}]
    return segments, unreadable, []


def extract(job: ExtractJob) -> ExtractResult:
    content = decode_content(job)
    if job.input.media_type == "application/pdf":
        if not content.startswith(b"%PDF-"):
            raise DocumentRejected("File signature does not match PDF.")
        segments, unreadable, warnings = parse_pdf(content, job)
        parser = "pymupdf"
        parser_version = pymupdf.__version__
    else:
        if not content.startswith(b"PK"):
            raise DocumentRejected("File signature does not match DOCX.")
        segments, unreadable, warnings = parse_docx(content, job)
        parser = "python-docx"
        import docx

        parser_version = docx.__version__

    return ExtractResult(
        job_id=job.job_id,
        run_id=job.run_id,
        idempotency_key=job.idempotency_key,
        parser=parser,
        parser_version=parser_version,
        status="correction_required" if unreadable else "ready",
        segments=segments,
        unreadable_units=unreadable,
        warnings=warnings,
    )
