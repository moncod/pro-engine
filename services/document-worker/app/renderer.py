from __future__ import annotations

import base64
import hashlib
import io
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor
from .contracts import RenderJob, RenderResult, RenderedArtifact

FONT_PATH = Path(__file__).resolve().parents[1] / "assets" / "fonts" / "NotoSansKhmer.ttf"


def _markdown(job: RenderJob) -> bytes:
    km = job.language == "km"
    labels = {
        "state": "ស្ថានភាព" if km else "State", "language": "ភាសា" if km else "Language",
        "project_spec": "ProjectSpec", "template": "គំរូ" if km else "Template",
        "snapshot": "កំណែ ProjectSpec" if km else "ProjectSpec snapshot",
        "snapshot_hash": "លេខផ្ទៀងផ្ទាត់កំណែ" if km else "Snapshot hash",
        "approved": "បានអនុម័ត" if km else "APPROVED",
        "draft": "សេចក្តីព្រាង មិនទាន់អនុម័ត" if km else "DRAFT NOT APPROVED",
        "unresolved": "សំណួរមិនទាន់ដោះស្រាយ" if km else "Unresolved questions",
        "provisional": "បណ្ដោះអាសន្ន - ត្រូវការភស្តុតាងអនុវត្ត ឬការទទួលយកពីមនុស្ស។" if km else "PROVISIONAL - requires implementation evidence or human acceptance.",
        "requirements": "តម្រូវការ" if km else "Requirements", "sources": "ឯកសារយោងប្រភព" if km else "Source references",
        "traceability": "ឧបសម្ព័ន្ធតាមដានប្រភព" if km else "Traceability appendix",
        "source_versions": "កំណែប្រភព" if km else "Source versions",
        "translation": "ត្រូវការពិនិត្យការបកប្រែ" if km else "Translation review required",
    }
    state = labels["approved"] if job.state == "approved" else labels["draft"]
    lines = [f"# {job.title}", "", f"**{labels['state']}:** {state}", f"**{labels['language']}:** {'ខ្មែរ' if km else 'English'}"]
    if job.snapshot_id:
        lines.extend([f"**{labels['snapshot']}:** {job.snapshot_id}", f"**{labels['snapshot_hash']}:** `{job.snapshot_hash}`"])
    else:
        lines.append(f"**{labels['project_spec']}:** {labels['draft']}")
    lines.extend([f"**{labels['template']}:** {job.template_version}", ""])
    if job.unresolved_questions:
        lines.extend([f"## {labels['unresolved']}", "", *[f"- {item}" for item in job.unresolved_questions], ""])
    for group in job.groups:
        lines.extend([f"# {group.title}", ""])
        for section in group.sections:
            lines.extend([f"## {section.heading}", ""])
            if section.provisional:
                lines.extend([f"**{labels['provisional']}**", ""])
            lines.extend([section.body, ""])
            if section.requirement_ids:
                lines.extend([f"{labels['requirements']}: {', '.join(section.requirement_ids)}", ""])
            if section.provenance:
                lines.extend([f"{labels['sources']}:", *[f"- {item}" for item in section.provenance], ""])
    lines.extend([f"# {labels['traceability']}", "", f"{labels['source_versions']}: {', '.join(str(item) for item in job.source_version_ids)}", ""])
    if job.translation_review:
        lines.extend([f"## {labels['translation']}", "", *[f"- {item}" for item in job.translation_review], ""])
    return "\n".join(lines).encode("utf-8")


def _set_run_font(run, size: float | None = None, bold: bool | None = None) -> None:
    run.font.name = "Noto Sans Khmer"
    run._element.get_or_add_rPr().rFonts.set(qn("w:ascii"), "Noto Sans Khmer")
    run._element.get_or_add_rPr().rFonts.set(qn("w:hAnsi"), "Noto Sans Khmer")
    run._element.get_or_add_rPr().rFonts.set(qn("w:eastAsia"), "Noto Sans Khmer")
    if size: run.font.size = Pt(size)
    if bold is not None: run.bold = bold


def _remove_paragraph_borders(element) -> None:
    properties = element.get_or_add_pPr()
    borders = properties.find(qn("w:pBdr"))
    if borders is not None:
        properties.remove(borders)


def _add_bullet(document: Document, text: str, size: float = 10.0) -> None:
    paragraph = document.add_paragraph()
    paragraph.paragraph_format.left_indent = Inches(0.2)
    paragraph.paragraph_format.first_line_indent = Inches(-0.15)
    _set_run_font(paragraph.add_run(f"- {text}"), size)


def _docx(job: RenderJob) -> bytes:
    km = job.language == "km"
    document = Document()
    section = document.sections[0]
    section.page_width, section.page_height = Inches(8.5), Inches(11)
    section.top_margin = section.bottom_margin = Inches(0.75)
    section.left_margin = section.right_margin = Inches(0.85)
    for style_name, size in [("Normal", 10.5), ("Title", 24), ("Heading 1", 16), ("Heading 2", 12.5)]:
        style = document.styles[style_name]
        style.font.name = "Noto Sans Khmer"; style.font.size = Pt(size); style.font.color.rgb = RGBColor(0, 0, 0)
        style._element.get_or_add_rPr().rFonts.set(qn("w:eastAsia"), "Noto Sans Khmer")
    _remove_paragraph_borders(document.styles["Title"]._element)
    document.styles["Normal"].paragraph_format.line_spacing = 1.15
    document.styles["Normal"].paragraph_format.space_after = Pt(6)
    for style_name in ("Heading 1", "Heading 2"):
        document.styles[style_name].paragraph_format.keep_with_next = True
        document.styles[style_name].paragraph_format.space_before = Pt(12)
        document.styles[style_name].paragraph_format.space_after = Pt(5)
    title = document.add_paragraph(style="Title"); _remove_paragraph_borders(title._element); _set_run_font(title.add_run(job.title), 24, True)
    intro = document.add_paragraph()
    state = ("PROJECTSPEC បានអនុម័ត" if job.state == "approved" else "សេចក្តីព្រាង មិនទាន់អនុម័ត") if km else ("APPROVED PROJECTSPEC" if job.state == "approved" else "DRAFT NOT APPROVED")
    language_label = "ភាសា ខ្មែរ" if km else "Language English"
    template_label = "គំរូ" if km else "Template"
    _set_run_font(intro.add_run(f"{state} | {language_label} | {template_label} {job.template_version}"), 10, True)
    if job.snapshot_id:
        snapshot_label = "កំណែ ProjectSpec" if km else "ProjectSpec snapshot"
        hash_label = "លេខផ្ទៀងផ្ទាត់កំណែ" if km else "Snapshot hash"
        p = document.add_paragraph(); _set_run_font(p.add_run(f"{snapshot_label} {job.snapshot_id}\n{hash_label} {job.snapshot_hash}"), 9)
    if job.unresolved_questions:
        document.add_heading("សំណួរមិនទាន់ដោះស្រាយ" if km else "Unresolved questions", level=1)
        for item in job.unresolved_questions:
            _add_bullet(document, item, 10.5)
    for group in job.groups:
        document.add_heading(group.title, level=1)
        for item in group.sections:
            document.add_heading(item.heading, level=2)
            if item.provisional:
                warning = "បណ្ដោះអាសន្ន - ត្រូវការភស្តុតាងអនុវត្ត ឬការទទួលយកពីមនុស្ស។" if km else "PROVISIONAL - requires implementation evidence or human acceptance."
                p = document.add_paragraph(); _set_run_font(p.add_run(warning), 9, True)
            p = document.add_paragraph(); _set_run_font(p.add_run(item.body), 10.5)
            if item.requirement_ids:
                p.paragraph_format.keep_with_next = True
                requirements = document.add_paragraph()
                requirements.paragraph_format.keep_with_next = bool(item.provenance)
                _set_run_font(requirements.add_run(("តម្រូវការ: " if km else "Requirements: ")), 9, True)
                _set_run_font(requirements.add_run(", ".join(item.requirement_ids)), 9)
            if item.provenance:
                label = document.add_paragraph()
                _set_run_font(label.add_run("ឯកសារយោងប្រភព" if km else "Source references"), 9, True)
                label.paragraph_format.keep_with_next = True
                for source in item.provenance:
                    _add_bullet(document, source, 9)
    document.add_heading("ឧបសម្ព័ន្ធតាមដានប្រភព" if km else "Traceability appendix", level=1)
    source_label = "កំណែប្រភព: " if km else "Source versions: "
    p = document.add_paragraph(); _set_run_font(p.add_run(source_label + ", ".join(str(item) for item in job.source_version_ids)), 10)
    if job.translation_review:
        document.add_heading("ត្រូវការពិនិត្យការបកប្រែ" if km else "Translation review required", level=2)
        for item in job.translation_review:
            _add_bullet(document, item, 10)
    footer = document.sections[0].footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    _set_run_font(footer.add_run("TOR2Build | "), 8)
    field = OxmlElement("w:fldSimple")
    field.set(qn("w:instr"), "PAGE")
    footer._p.append(field)
    stream = io.BytesIO(); document.save(stream); return stream.getvalue()


def _soffice_path() -> str:
    configured = os.getenv("TOR2BUILD_SOFFICE_PATH")
    candidates = [configured, shutil.which("soffice"), "/Applications/LibreOffice.app/Contents/MacOS/soffice"]
    for candidate in candidates:
        if candidate and Path(candidate).is_file():
            return candidate
    raise RuntimeError("LibreOffice soffice is required for deterministic PDF rendering.")


def _pdf(docx_content: bytes) -> bytes:
    if not FONT_PATH.exists():
        raise RuntimeError("Bundled Noto Sans Khmer font is missing.")
    with tempfile.TemporaryDirectory(prefix="tor2build-render-") as directory:
        root = Path(directory)
        input_path = root / "document.docx"
        output_path = root / "document.pdf"
        cache_path = root / "font-cache"
        profile_path = root / "libreoffice-profile"
        cache_path.mkdir()
        input_path.write_bytes(docx_content)
        font_config = root / "fonts.conf"
        font_config.write_text(
            "<?xml version='1.0'?><!DOCTYPE fontconfig SYSTEM 'fonts.dtd'>"
            f"<fontconfig><dir>{FONT_PATH.parent}</dir><cachedir>{cache_path}</cachedir></fontconfig>",
            encoding="utf-8",
        )
        environment = os.environ.copy()
        environment["FONTCONFIG_FILE"] = str(font_config)
        result = subprocess.run(
            [
                _soffice_path(),
                f"-env:UserInstallation={profile_path.as_uri()}",
                "--headless",
                "--norestore",
                "--convert-to",
                "pdf",
                "--outdir",
                str(root),
                str(input_path),
            ],
            capture_output=True,
            check=False,
            env=environment,
            text=True,
            timeout=90,
        )
        if result.returncode != 0 or not output_path.is_file():
            detail = (result.stderr or result.stdout).strip()[-1000:]
            raise RuntimeError(f"LibreOffice PDF conversion failed: {detail}")
        return output_path.read_bytes()


def render(job: RenderJob) -> RenderResult:
    docx_content = _docx(job)
    outputs = [("md", "text/markdown; charset=utf-8", _markdown(job)),
               ("docx", "application/vnd.openxmlformats-officedocument.wordprocessingml.document", docx_content),
               ("pdf", "application/pdf", _pdf(docx_content))]
    artifacts = [RenderedArtifact(format=fmt, media_type=media, filename=f"project-documents-{job.language}.{fmt}",
                                  content_base64=base64.b64encode(content).decode(), sha256=hashlib.sha256(content).hexdigest())
                 for fmt, media, content in outputs]
    return RenderResult(job_id=job.job_id, run_id=job.run_id, idempotency_key=job.idempotency_key,
                        renderer="tor2build-documents", renderer_version="1.0.0", artifacts=artifacts)
