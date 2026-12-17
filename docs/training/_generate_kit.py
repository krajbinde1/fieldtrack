# Generates the SkillNexus ERP training kit. Documentation only.
# Does not read production data and does not change the application.
from __future__ import annotations

import zipfile
from pathlib import Path

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor
from openpyxl import Workbook
from openpyxl.styles import Alignment, Font, PatternFill
from PIL import Image, ImageDraw, ImageFont
from pptx import Presentation
from pptx.dml.color import RGBColor as PColor
from pptx.enum.text import PP_ALIGN
from pptx.util import Inches as PInches
from pptx.util import Pt as PPt
from reportlab.lib.colors import Color, white
from reportlab.lib.enums import TA_JUSTIFY, TA_LEFT
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle
from reportlab.lib.units import mm
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import (
    PageBreak,
    Paragraph,
    SimpleDocTemplate,
    Spacer,
    Table,
    TableStyle,
)

ROOT = Path(__file__).resolve().parent
FONT_PATH = r"C:\Windows\Fonts\Nirmala.ttc"
pdfmetrics.registerFont(TTFont("Nirmala", FONT_PATH, subfontIndex=0))
pdfmetrics.registerFont(TTFont("Nirmala-Bold", FONT_PATH, subfontIndex=1))

TEAL = "0F766E"
TEAL_RGB = (15, 118, 110)
GOLD = "B45309"
DATE = "17 December 2026"
COMMIT = "6ed2ddcf72cb26de649f641b55594b5cacfdc580"
APP = "Mobile 1.0.12 (build 21); web panel on the same source commit"
WORDMARK = "SkillNexus ERP"
TAG = "Everything in One Ecosystem."
DEV = "Developed by Codevizor Technologies Pvt. Ltd."
NOTE = (
    "This training kit uses the SkillNexus ERP name. The installed application "
    "still shows the previous product name on many screens. Keep those screenshots "
    "as they are. Do not treat the on-screen name as a documentation error."
)

FOLDERS = [
    "01_Complete_User_Manuals",
    "02_Role_Wise_Manuals",
    "03_Module_Wise_Manuals",
    "04_Payroll_Training",
    "05_Finance_Training",
    "06_Training_Presentations",
    "07_Workflow_Diagrams",
    "08_Screenshots",
    "09_Trainer_Guide",
    "10_SOP",
    "11_Practical_Exercises",
    "12_Training_Assessments",
    "13_Quick_Reference_Guides",
    "14_Sample_Reports",
    "15_Training_Verification",
]


def money(paise: int) -> str:
    sign = "-" if paise < 0 else ""
    paise = abs(int(paise))
    return f"{sign}₹{paise // 100:,}.{paise % 100:02d}"


def portion(gross_paise: int, half_units: int, calendar_days: int) -> int:
    full = calendar_days * 2
    if half_units >= full:
        return gross_paise
    numerator = gross_paise * half_units
    quotient, remainder = divmod(numerator, full)
    if remainder * 2 >= full:
        quotient += 1
    return quotient


def examples() -> dict:
    g = 3_100_000
    out = {
        "gross": money(g),
        "full": money(portion(g, 62, 31)),
        "one_absent_earned": money(portion(g, 60, 31)),
        "one_absent_ded": money(g - portion(g, 60, 31)),
        "two_absent_earned": money(portion(g, 58, 31)),
        "two_absent_ded": money(g - portion(g, 58, 31)),
        "half_earned": money(portion(g, 61, 31)),
        "half_ded": money(g - portion(g, 61, 31)),
        "feb_absent_earned": money(portion(g, 54, 28)),
        "feb_absent_ded": money(g - portion(g, 54, 28)),
        "leap_absent_earned": money(portion(g, 56, 29)),
        "leap_absent_ded": money(g - portion(g, 56, 29)),
        "join": money(portion(g, 32, 31)),
        "exit": money(portion(g, 20, 31)),
    }
    s1 = portion(2_000_000, 30, 31)
    s2 = portion(4_000_000, 32, 31)
    out["rev1"] = money(s1)
    out["rev2"] = money(s2)
    out["rev"] = money(s1 + s2)
    return out


EX = examples()


def set_run_font(run, size=11, bold=False, color=None):
    run.font.name = "Nirmala UI"
    run._element.rPr.rFonts.set(qn("w:eastAsia"), "Nirmala UI")
    run.font.size = Pt(size)
    run.bold = bold
    if color:
        run.font.color.rgb = RGBColor(*color)


def add_footer(doc):
    section = doc.sections[0]
    section.page_width = Cm(21.0)
    section.page_height = Cm(29.7)
    section.left_margin = Cm(1.7)
    section.right_margin = Cm(1.7)
    section.top_margin = Cm(1.8)
    section.bottom_margin = Cm(1.8)
    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = footer.add_run(f"{WORDMARK}  |  {TAG}  |  {DEV}  |  {DATE}")
    set_run_font(run, 8, color=(90, 90, 90))
    header = section.header.paragraphs[0]
    header.alignment = WD_ALIGN_PARAGRAPH.RIGHT
    h = header.add_run(f"{WORDMARK}  ·  Training Kit  ·  {DATE}")
    set_run_font(h, 9, color=TEAL_RGB)


def write_docx(path: Path, title: str, blocks: list, lang="en"):
    doc = Document()
    add_footer(doc)
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r = p.add_run(WORDMARK)
    set_run_font(r, 28, True, TEAL_RGB)
    p2 = doc.add_paragraph()
    p2.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r2 = p2.add_run(TAG)
    set_run_font(r2, 14, False, (180, 83, 9))
    p3 = doc.add_paragraph()
    p3.alignment = WD_ALIGN_PARAGRAPH.CENTER
    r3 = p3.add_run("Integrated Skill Development & Workforce Management System\n" + DEV)
    set_run_font(r3, 11)
    doc.add_paragraph()
    t = doc.add_paragraph()
    t.alignment = WD_ALIGN_PARAGRAPH.CENTER
    rt = t.add_run(title)
    set_run_font(rt, 20, True, TEAL_RGB)
    meta = doc.add_paragraph()
    meta.alignment = WD_ALIGN_PARAGRAPH.CENTER
    rm = meta.add_run(
        f"Document version 1.0\nPreparation date: {DATE}\nApplication reviewed: {APP}\nSource commit reviewed: {COMMIT}\nLanguage: {'Marathi' if lang == 'mr' else 'English'}"
    )
    set_run_font(rm, 10)
    box = doc.add_paragraph()
    rb = box.add_run(NOTE)
    set_run_font(rb, 10, color=(120, 53, 15))
    doc.add_page_break()
    toc = doc.add_paragraph()
    tr = toc.add_run("Contents" if lang == "en" else "अनुक्रमणिका")
    set_run_font(tr, 16, True, TEAL_RGB)
    for kind, text in blocks:
        if kind == "h1":
            item = doc.add_paragraph()
            ir = item.add_run(text)
            set_run_font(ir, 12, True)
    doc.add_page_break()
    for kind, text in blocks:
        if kind == "h1":
            para = doc.add_paragraph()
            run = para.add_run(text)
            set_run_font(run, 16, True, TEAL_RGB)
        elif kind == "h2":
            para = doc.add_paragraph()
            run = para.add_run(text)
            set_run_font(run, 13, True, (17, 94, 89))
        elif kind == "p":
            para = doc.add_paragraph()
            run = para.add_run(text)
            set_run_font(run, 11)
        elif kind == "note":
            para = doc.add_paragraph()
            run = para.add_run(text)
            set_run_font(run, 11, True, (146, 64, 14))
        elif kind == "bullets":
            for item in text:
                para = doc.add_paragraph(style="List Bullet")
                run = para.add_run(item)
                set_run_font(run, 11)
        elif kind == "steps":
            for i, step in enumerate(text, 1):
                para = doc.add_paragraph()
                run = para.add_run(f"{i}. {step}")
                set_run_font(run, 11)
        elif kind == "table":
            rows = text
            table = doc.add_table(rows=len(rows), cols=len(rows[0]))
            table.style = "Table Grid"
            for ri, row in enumerate(rows):
                for ci, cell in enumerate(row):
                    table.rows[ri].cells[ci].text = ""
                    para = table.rows[ri].cells[ci].paragraphs[0]
                    run = para.add_run(str(cell))
                    set_run_font(run, 9, bold=(ri == 0))
            doc.add_paragraph()
    path.parent.mkdir(parents=True, exist_ok=True)
    doc.save(path)


def pdf_header_footer(canvas, doc):
    canvas.saveState()
    canvas.setFillColor(Color(15 / 255, 118 / 255, 110 / 255))
    canvas.rect(0, A4[1] - 16 * mm, A4[0], 16 * mm, fill=1, stroke=0)
    canvas.setFillColor(white)
    canvas.setFont("Nirmala-Bold", 11)
    canvas.drawString(16 * mm, A4[1] - 10 * mm, WORDMARK)
    canvas.setFont("Nirmala", 8)
    canvas.drawRightString(A4[0] - 16 * mm, A4[1] - 10 * mm, TAG)
    canvas.setFillColor(Color(0.35, 0.35, 0.35))
    canvas.setFont("Nirmala", 8)
    canvas.drawString(16 * mm, 10 * mm, DEV)
    canvas.drawRightString(A4[0] - 16 * mm, 10 * mm, f"{DATE}   {doc.page}")
    canvas.restoreState()


def write_pdf(path: Path, title: str, blocks: list):
    path.parent.mkdir(parents=True, exist_ok=True)
    styles = {
        "h1": ParagraphStyle("h1", fontName="Nirmala-Bold", fontSize=14, textColor=Color(15 / 255, 118 / 255, 110 / 255), spaceBefore=10, spaceAfter=6, leading=18),
        "h2": ParagraphStyle("h2", fontName="Nirmala-Bold", fontSize=12, textColor=Color(17 / 255, 94 / 255, 89 / 255), spaceBefore=8, spaceAfter=4, leading=16),
        "p": ParagraphStyle("p", fontName="Nirmala", fontSize=10, leading=14, alignment=TA_JUSTIFY, spaceAfter=4),
        "note": ParagraphStyle("note", fontName="Nirmala-Bold", fontSize=10, leading=14, textColor=Color(0.55, 0.25, 0.05), spaceAfter=6),
    }
    story = []
    story.append(Paragraph(WORDMARK, ParagraphStyle("c", fontName="Nirmala-Bold", fontSize=22, alignment=1, textColor=Color(15 / 255, 118 / 255, 110 / 255))))
    story.append(Spacer(1, 4 * mm))
    story.append(Paragraph(title, ParagraphStyle("t", fontName="Nirmala-Bold", fontSize=16, alignment=1, leading=20)))
    story.append(Spacer(1, 3 * mm))
    story.append(Paragraph(f"{TAG}<br/>{DEV}<br/>Version 1.0 · {DATE}<br/>Commit {COMMIT}", ParagraphStyle("m", fontName="Nirmala", fontSize=9, alignment=1, leading=13)))
    story.append(Spacer(1, 4 * mm))
    story.append(Paragraph(NOTE, styles["note"]))
    story.append(PageBreak())
    for kind, text in blocks:
        if kind in ("h1", "h2", "p", "note"):
            safe = str(text).replace("&", "&amp;").replace("<", "&lt;").replace(">", "&gt;").replace("\n", "<br/>")
            story.append(Paragraph(safe, styles[kind]))
        elif kind == "bullets":
            for item in text:
                safe = "• " + str(item).replace("&", "&amp;").replace("<", "&lt;")
                story.append(Paragraph(safe, styles["p"]))
        elif kind == "steps":
            for i, step in enumerate(text, 1):
                safe = f"{i}. " + str(step).replace("&", "&amp;").replace("<", "&lt;")
                story.append(Paragraph(safe, styles["p"]))
        elif kind == "table":
            data = [[Paragraph(str(c).replace("&", "&amp;"), ParagraphStyle("td", fontName="Nirmala", fontSize=8, leading=10)) for c in row] for row in text]
            tbl = Table(data, repeatRows=1)
            tbl.setStyle(TableStyle([
                ("BACKGROUND", (0, 0), (-1, 0), Color(15 / 255, 118 / 255, 110 / 255)),
                ("TEXTCOLOR", (0, 0), (-1, 0), white),
                ("FONTNAME", (0, 0), (-1, 0), "Nirmala-Bold"),
                ("GRID", (0, 0), (-1, -1), 0.3, Color(0.7, 0.7, 0.7)),
                ("VALIGN", (0, 0), (-1, -1), "TOP"),
                ("LEFTPADDING", (0, 0), (-1, -1), 3),
                ("RIGHTPADDING", (0, 0), (-1, -1), 3),
                ("TOPPADDING", (0, 0), (-1, -1), 2),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 2),
            ]))
            story.append(tbl)
            story.append(Spacer(1, 3 * mm))
    doc = SimpleDocTemplate(str(path), pagesize=A4, leftMargin=16 * mm, rightMargin=16 * mm, topMargin=22 * mm, bottomMargin=16 * mm, title=title, author=DEV)
    doc.build(story, onFirstPage=pdf_header_footer, onLaterPages=pdf_header_footer)


def write_md(path: Path, title: str, blocks: list):
    lines = [
        f"# {title}",
        "",
        f"**{WORDMARK}**",
        "",
        f"*{TAG}*",
        "",
        DEV,
        "",
        f"Version 1.0 · {DATE}",
        "",
        f"Application reviewed: {APP}",
        "",
        f"Source commit reviewed: `{COMMIT}`",
        "",
        f"> {NOTE}",
        "",
    ]
    for kind, text in blocks:
        if kind == "h1":
            lines += [f"## {text}", ""]
        elif kind == "h2":
            lines += [f"### {text}", ""]
        elif kind == "p":
            lines += [text, ""]
        elif kind == "note":
            lines += [f"> **{text}**", ""]
        elif kind == "bullets":
            lines += [*(f"- {x}" for x in text), ""]
        elif kind == "steps":
            lines += [*(f"{i}. {x}" for i, x in enumerate(text, 1)), ""]
        elif kind == "table":
            rows = text
            lines.append("| " + " | ".join(str(c).replace("|", "/") for c in rows[0]) + " |")
            lines.append("| " + " | ".join("---" for _ in rows[0]) + " |")
            for row in rows[1:]:
                lines.append("| " + " | ".join(str(c).replace("|", "/") for c in row) + " |")
            lines.append("")
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text("\n".join(lines), encoding="utf-8")


def emit(folder: str, stem: str, title: str, blocks: list, lang="en"):
    base = ROOT / folder
    write_md(base / f"{stem}.md", title, blocks)
    write_docx(base / f"{stem}.docx", title, blocks, lang)
    write_pdf(base / f"{stem}.pdf", title, blocks)


def slide(prs, title, bullets, subtitle=None):
    layout = prs.slide_layouts[6]
    s = prs.slides.add_slide(layout)
    bar = s.shapes.add_shape(1, PInches(0), PInches(0), PInches(13.333), PInches(0.9))
    bar.fill.solid()
    bar.fill.fore_color.rgb = PColor(15, 118, 110)
    bar.line.fill.background()
    box = s.shapes.add_textbox(PInches(0.4), PInches(0.15), PInches(12.4), PInches(0.6))
    tf = box.text_frame
    tf.text = title
    tf.paragraphs[0].font.size = PPt(26)
    tf.paragraphs[0].font.bold = True
    tf.paragraphs[0].font.color.rgb = PColor(255, 255, 255)
    tf.paragraphs[0].font.name = "Nirmala UI"
    body = s.shapes.add_textbox(PInches(0.55), PInches(1.2), PInches(12.2), PInches(5.6))
    btf = body.text_frame
    btf.word_wrap = True
    if subtitle:
        p = btf.paragraphs[0]
        p.text = subtitle
        p.font.size = PPt(16)
        p.font.bold = True
        p.font.color.rgb = PColor(180, 83, 9)
        p.font.name = "Nirmala UI"
    else:
        btf.text = ""
    for i, item in enumerate(bullets):
        p = btf.paragraphs[0] if i == 0 and not subtitle else btf.add_paragraph()
        p.text = item
        p.level = 0
        p.font.size = PPt(20)
        p.font.name = "Nirmala UI"
        p.font.color.rgb = PColor(30, 41, 59)
        p.space_after = PPt(10)
    foot = s.shapes.add_textbox(PInches(0.4), PInches(7.05), PInches(12.4), PInches(0.35))
    fp = foot.text_frame.paragraphs[0]
    fp.text = f"{WORDMARK}  ·  {TAG}  ·  {DEV}"
    fp.font.size = PPt(12)
    fp.font.color.rgb = PColor(100, 116, 139)
    fp.font.name = "Nirmala UI"


def write_pptx(path: Path, deck_title: str, slides: list):
    prs = Presentation()
    prs.slide_width = PInches(13.333)
    prs.slide_height = PInches(7.5)
    prs.core_properties.title = deck_title
    prs.core_properties.author = "Codevizor Technologies Pvt. Ltd."
    prs.core_properties.subject = WORDMARK
    cover = prs.slides.add_slide(prs.slide_layouts[6])
    shape = cover.shapes.add_shape(1, 0, 0, prs.slide_width, prs.slide_height)
    shape.fill.solid()
    shape.fill.fore_color.rgb = PColor(15, 118, 110)
    shape.line.fill.background()
    box = cover.shapes.add_textbox(PInches(0.7), PInches(1.8), PInches(12), PInches(3.5))
    tf = box.text_frame
    tf.word_wrap = True
    p = tf.paragraphs[0]
    p.text = WORDMARK
    p.font.size = PPt(48)
    p.font.bold = True
    p.font.color.rgb = PColor(255, 255, 255)
    p.font.name = "Nirmala UI"
    p2 = tf.add_paragraph()
    p2.text = deck_title
    p2.font.size = PPt(28)
    p2.font.color.rgb = PColor(255, 255, 255)
    p2.font.name = "Nirmala UI"
    p3 = tf.add_paragraph()
    p3.text = f"{TAG}\n{DEV}\n{DATE}  ·  Version 1.0"
    p3.font.size = PPt(16)
    p3.font.color.rgb = PColor(204, 251, 241)
    p3.font.name = "Nirmala UI"
    for title, bullets in slides:
        slide(prs, title, bullets)
    path.parent.mkdir(parents=True, exist_ok=True)
    prs.save(path)


def font(size):
    return ImageFont.truetype(FONT_PATH, size, index=0)


def diagram(path: Path, title: str, nodes: list[tuple[str, str]]):
    w, h = 1600, 220 + len(nodes) * 110
    img = Image.new("RGB", (w, h), "white")
    d = ImageDraw.Draw(img)
    d.rectangle((0, 0, w, 90), fill=(15, 118, 110))
    d.text((40, 24), title, font=font(32), fill="white")
    d.text((40, 62), f"{WORDMARK}  ·  {TAG}", font=font(16), fill=(204, 251, 241))
    y = 120
    for i, (role, action) in enumerate(nodes):
        d.rounded_rectangle((40, y, 420, y + 70), radius=12, fill=(240, 253, 250), outline=(15, 118, 110), width=2)
        d.text((55, y + 18), role, font=font(22), fill=(15, 118, 110))
        d.rounded_rectangle((500, y, 1500, y + 70), radius=12, fill=(248, 250, 252), outline=(148, 163, 184), width=2)
        d.text((520, y + 18), action, font=font(20), fill=(15, 23, 42))
        if i < len(nodes) - 1:
            d.line((230, y + 70, 230, y + 110), fill=(15, 118, 110), width=3)
            d.polygon([(222, y + 104), (238, y + 104), (230, y + 114)], fill=(15, 118, 110))
        y += 110
    d.text((40, h - 36), "Rejection returns the record to the previous responsible role with a reason. A locked approved record is not edited in place.", font=font(16), fill=(71, 85, 105))
    path.parent.mkdir(parents=True, exist_ok=True)
    img.save(path)


def style_xlsx(ws):
    ws.sheet_view.showGridLines = False
    ws.page_setup.orientation = "landscape"
    ws.page_setup.fitToPage = True
    ws.page_setup.fitToWidth = 1
    ws.page_setup.fitToHeight = 1
    ws.oddHeader.left.text = WORDMARK
    ws.oddFooter.left.text = "Demonstration data only. Not a live payment file."
    ws.oddFooter.right.text = DATE
    for col in ws.columns:
        letter = col[0].column_letter
        width = 14
        for cell in col:
            if cell.value:
                width = max(width, min(42, len(str(cell.value)) + 2))
        ws.column_dimensions[letter].width = width
    ws.row_dimensions[1].height = 22
    for cell in ws[1]:
        cell.font = Font(name="Calibri", bold=True, color="FFFFFF")
        cell.fill = PatternFill("solid", fgColor=TEAL)
        cell.alignment = Alignment(wrap_text=True, vertical="center")
    for row in ws.iter_rows(min_row=2):
        for cell in row:
            cell.font = Font(name="Calibri", size=11)
            cell.alignment = Alignment(wrap_text=True, vertical="center")


def workbook(path: Path, sheets: list[tuple[str, list[list]]]):
    wb = Workbook()
    for i, (name, rows) in enumerate(sheets):
        ws = wb.active if i == 0 else wb.create_sheet()
        ws.title = name[:31]
        for row in rows:
            ws.append(row)
        style_xlsx(ws)
        ws.auto_filter.ref = ws.dimensions
        ws.freeze_panes = "A2"
    path.parent.mkdir(parents=True, exist_ok=True)
    wb.save(path)


def module(name, purpose, roles, path, prereq, steps, fields, result, flow, rules, limits, mistakes, trouble, exercise, faq):
    return [
        ("h1", name),
        ("h2", "Purpose"),
        ("p", purpose),
        ("h2", "Authorized roles"),
        ("p", roles),
        ("h2", "Navigation path"),
        ("p", path),
        ("h2", "Prerequisites"),
        ("p", prereq),
        ("h2", "Screenshot"),
        ("note", "No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application."),
        ("h2", "Step-by-step instructions"),
        ("steps", steps),
        ("h2", "Important fields"),
        ("bullets", fields),
        ("h2", "Expected result"),
        ("p", result),
        ("h2", "Approval workflow"),
        ("p", flow),
        ("h2", "Important rules"),
        ("bullets", rules),
        ("h2", "Access restrictions"),
        ("p", limits),
        ("h2", "Common mistakes"),
        ("bullets", mistakes),
        ("h2", "Troubleshooting"),
        ("bullets", trouble),
        ("h2", "Practical exercise"),
        ("p", exercise),
        ("h2", "Frequently asked questions"),
        ("bullets", faq),
    ]
