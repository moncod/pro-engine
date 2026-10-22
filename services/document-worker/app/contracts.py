from __future__ import annotations

from datetime import datetime
from typing import Any, Literal
from uuid import UUID

from pydantic import BaseModel, ConfigDict, Field


class Limits(BaseModel):
    model_config = ConfigDict(extra="forbid")

    max_bytes: int = Field(ge=1, le=25_000_000)
    max_pages: int = Field(ge=1, le=500)
    max_segments: int = Field(ge=1, le=100_000)
    max_docx_members: int = Field(default=2_000, ge=1, le=10_000)
    max_docx_expanded_bytes: int = Field(default=100_000_000, ge=1, le=500_000_000)


class ExtractInput(BaseModel):
    model_config = ConfigDict(extra="forbid")

    filename: str = Field(min_length=1, max_length=255)
    media_type: Literal[
        "application/pdf",
        "application/vnd.openxmlformats-officedocument.wordprocessingml.document",
    ]
    content_base64: str = Field(min_length=4)


class ExtractJob(BaseModel):
    model_config = ConfigDict(extra="forbid")

    contract_version: Literal["1"]
    job_id: UUID
    run_id: UUID
    workspace_id: UUID
    project_id: UUID
    source_version_id: UUID
    operation: Literal["extract-source"]
    parser: Literal["digital-pdf-docx"]
    parser_contract_version: Literal["1"]
    idempotency_key: str = Field(min_length=16, max_length=200)
    lease_token: str = Field(min_length=32, max_length=500)
    lease_expires_at: datetime
    deadline_at: datetime
    input: ExtractInput
    limits: Limits


class Segment(BaseModel):
    position: int
    kind: Literal["heading", "paragraph", "table", "table_cell"]
    text: str
    anchor_type: Literal["pdf", "docx"]
    anchor: dict[str, Any]
    structured_data: dict[str, Any] | None = None
    layout_ambiguous: bool = False


class ExtractResult(BaseModel):
    contract_version: Literal["1"] = "1"
    job_id: UUID
    run_id: UUID
    idempotency_key: str
    parser: str
    parser_version: str
    status: Literal["ready", "correction_required"]
    segments: list[Segment]
    unreadable_units: list[dict[str, Any]]
    warnings: list[str]
    ocr_used: Literal[False] = False


class DocumentSection(BaseModel):
    model_config = ConfigDict(extra="forbid")

    heading: str = Field(min_length=1, max_length=255)
    body: str
    requirement_ids: list[str]
    provenance: list[str]
    provisional: bool = False


class DocumentGroup(BaseModel):
    model_config = ConfigDict(extra="forbid")

    slug: str = Field(pattern=r"^[a-z0-9-]+$")
    title: str = Field(min_length=1, max_length=255)
    sections: list[DocumentSection]


class RenderJob(BaseModel):
    model_config = ConfigDict(extra="forbid")

    contract_version: Literal["1"]
    job_id: UUID
    run_id: UUID
    workspace_id: UUID
    project_id: UUID
    idempotency_key: str = Field(min_length=16, max_length=200)
    lease_token: str = Field(min_length=32, max_length=500)
    lease_expires_at: datetime
    deadline_at: datetime
    language: Literal["en", "km"]
    state: Literal["draft", "approved"]
    title: str = Field(min_length=1, max_length=255)
    snapshot_id: UUID | None
    snapshot_hash: str | None = Field(default=None, pattern=r"^[a-f0-9]{64}$")
    template_version: Literal["1.0.0"]
    source_version_ids: list[UUID]
    glossary: dict[str, str]
    translation_review: list[str]
    unresolved_questions: list[str]
    groups: list[DocumentGroup] = Field(min_length=7, max_length=7)


class RenderedArtifact(BaseModel):
    format: Literal["md", "docx", "pdf"]
    media_type: str
    filename: str
    content_base64: str
    sha256: str


class RenderResult(BaseModel):
    contract_version: Literal["1"] = "1"
    job_id: UUID
    run_id: UUID
    idempotency_key: str
    renderer: str
    renderer_version: str
    artifacts: list[RenderedArtifact]
