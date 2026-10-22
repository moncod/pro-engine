#!/usr/bin/env python3
from __future__ import annotations

import sys
from datetime import UTC, datetime, timedelta
from pathlib import Path
from uuid import uuid4

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "services" / "document-worker"))

from app.contracts import RenderJob  # noqa: E402
from app.renderer import render  # noqa: E402

output = ROOT / "tmp" / "p07-qa"
output.mkdir(parents=True, exist_ok=True)
now = datetime.now(UTC)
groups = []
titles = [
    "សេចក្តីសង្ខេប និងវិសាលភាពគម្រោង",
    "តម្រូវការប្រព័ន្ធ និងលក្ខខណ្ឌទទួលយក",
    "លក្ខណៈបច្ចេកទេសបទពិសោធន៍អ្នកប្រើ",
    "ការរចនាបច្ចេកទេស ទិន្នន័យ និង API",
    "ផែនការប្រគល់ តួនាទី និងហានិភ័យ",
    "ផែនការសាកល្បង និងកញ្ចប់ UAT",
    "ការដាក់ឱ្យដំណើរការ និងការប្រគល់",
]
for index, title in enumerate(titles, 1):
    groups.append({"slug": f"group-{index}", "title": title, "sections": [{
        "heading": "ទិដ្ឋភាពទូទៅ",
        "body": "ប្រព័ន្ធត្រូវចុះបញ្ជីទ្រព្យសម្បត្តិ និងរក្សាលេខសម្គាល់វែង ASSET-KH-2026-000000000001។ "
                "អ្នកប្រើត្រូវពិនិត្យព័ត៌មានមុនរក្សាទុក។ លទ្ធផលសាកល្បងមិនទាន់ត្រូវបានអះអាងទេ។",
        "requirement_ids": ["FR-001", "NFR-001"],
        "provenance": ["PDF page 1 bbox 72,60,240,75", "DOCX table_index=0 row_index=1 cell_index=2"],
        "provisional": index >= 3,
    }]})

job = RenderJob.model_validate({
    "contract_version": "1", "job_id": str(uuid4()), "run_id": str(uuid4()),
    "workspace_id": str(uuid4()), "project_id": str(uuid4()), "idempotency_key": str(uuid4()),
    "lease_token": "qa-lease-token-that-is-longer-than-thirty-two-characters",
    "lease_expires_at": (now + timedelta(minutes=10)).isoformat(), "deadline_at": (now + timedelta(minutes=5)).isoformat(),
    "language": "km", "state": "approved", "title": "ឯកសារគម្រោងប្រព័ន្ធចុះបញ្ជីទ្រព្យសម្បត្តិ",
    "snapshot_id": str(uuid4()), "snapshot_hash": "d" * 64, "template_version": "1.0.0",
    "source_version_ids": [str(uuid4())], "glossary": {"asset": "ទ្រព្យសម្បត្តិ", "requirement": "តម្រូវការ"},
    "translation_review": ["ពាក្យបច្ចេកទេស API ត្រូវការអ្នកពិនិត្យភាសាខ្មែរ"], "unresolved_questions": [], "groups": groups,
})
result = render(job)
for artifact in result.artifacts:
    import base64
    path = output / artifact.filename
    path.write_bytes(base64.b64decode(artifact.content_base64))
    print(f"{path} {artifact.sha256}")
