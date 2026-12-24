"""Generate versioned inspection JSON masters from the DDU-GKY 2.0 Excel question master."""

from __future__ import annotations

import json
import re
import sys
from pathlib import Path

import openpyxl

ROOT = Path(__file__).resolve().parents[1]
DEFAULT_XLSX = Path(r"C:\Users\Krishna Rajbinde\Downloads\DDUGKY_2_0_Final_Inspection_Question_Master (1).xlsx")
OUT_DIR = ROOT / "resources" / "inspection"

SHEETS = [
    {
        "sheet": "01 PER",
        "file": "per_master.json",
        "checklist": "P",
        "version": "P-2.0",
        "inspection_type": "per",
        "full_name": "Project Execution Readiness (PER)",
        "sf": "SF 2.3A / SF 2.3A1",
        "expected": 85,
        "requirement_level": "project",
        "default_scope": "scheme",
    },
    {
        "sheet": "02 Training Centre DD",
        "file": "training_centre_dd_master.json",
        "checklist": "O",
        "version": "O-2.0",
        "inspection_type": "training_centre_dd",
        "full_name": "Due Diligence of Training Centre",
        "sf": "SF 4.2O",
        "expected": 216,
        "requirement_level": "centre",
        "default_scope": "centre",
    },
    {
        "sheet": "03 Residential DD",
        "file": "residential_dd_master.json",
        "checklist": "H",
        "version": "H-2.0",
        "inspection_type": "residential_dd",
        "full_name": "Due Diligence of Residential Facilities",
        "sf": "SF 4.2P",
        "expected": 94,
        "requirement_level": "facility",
        "default_scope": "facility",
    },
    {
        "sheet": "04 Regular Inspection",
        "file": "regular_inspection_master.json",
        "checklist": "B",
        "version": "B-2.0",
        "inspection_type": "regular",
        "full_name": "Regular / Ongoing Centre Inspection",
        "sf": "SF 5.2A",
        "expected": 170,
        "requirement_level": "centre",
        "default_scope": "centre",
    },
]

HOLD_MARKERS = (
    "do not auto-pass",
    "do not silently",
    "confirm",
    "discrepancy",
    "conflict",
    "not mathematically equal",
)


def split_bilingual(value: object) -> tuple[str, str]:
    text = str(value or "").replace("\r\n", "\n").strip()
    if not text:
        return "", ""
    parts = re.split(r"\n\s*\n", text, maxsplit=1)
    if len(parts) == 2:
        return parts[0].strip(), parts[1].strip()
    lines = [line.strip() for line in text.split("\n") if line.strip()]
    if len(lines) >= 2:
        return lines[0], "\n".join(lines[1:])
    return text, ""


def response_meta(response: str) -> dict:
    raw = (response or "").strip()
    lower = raw.lower()
    allows_na = "n/a" in lower
    negative = "yes = adverse" in lower or "yes = deviation" in lower
    details_only = lower in {
        "details",
        "details / n/a",
        "details / amount",
        "inr / n/a",
        "months",
        "selection",
        "rcc / non-rcc",
    }
    measurable = any(
        token in lower
        for token in (
            "count",
            "area",
            "length",
            "height",
            "distance",
            "dba",
            "mbps",
            "size",
            "%",
            "inr",
            "months",
            "calculated",
        )
    ) and not details_only
    if lower in {"inr / n/a", "months"}:
        measurable = True
        details_only = False
    yes_no = "yes / no" in lower or lower.startswith("pass / fail")
    selection = lower in {"selection", "rcc / non-rcc"} or lower.startswith("pass / fail")
    unit = None
    for token, mapped in (
        ("sq ft", "sq_ft"),
        ("sq. ft", "sq_ft"),
        ("length (ft)", "ft"),
        ("height (ft)", "ft"),
        ("distance (m)", "m"),
        ("distance (km)", "km"),
        ("dba", "dba"),
        ("mbps", "mbps"),
        ("inr", "inr"),
        ("months", "months"),
        ("%", "percent"),
        ("count", "count"),
        ("area", "sq_ft"),
        ("length", "ft"),
        ("height", "ft"),
        ("size", "ft"),
    ):
        if token in lower:
            unit = mapped
            break
    if details_only and lower.startswith("details"):
        answer_type = "details"
    elif selection and not yes_no:
        answer_type = "selection"
    elif measurable and yes_no:
        answer_type = "measurement"
    elif measurable:
        answer_type = "measurement"
    elif yes_no:
        answer_type = "compliance"
    else:
        answer_type = "details"
    allows_partial = measurable and any(token in lower for token in ("count", "area", "length", "height", "size", "required"))
    return {
        "response_type": raw,
        "answer_type": answer_type,
        "allows_na": allows_na,
        "allows_partial": allows_partial,
        "negative_question": negative,
        "measurement_unit": unit,
        "requires_details": details_only or lower.startswith("details") or lower in {"selection", "rcc / non-rcc"},
        "requires_yes_no": yes_no,
    }


def scoring_hold(note: str | None) -> bool:
    text = (note or "").strip().lower()
    if text == "":
        return False
    if text.startswith("repeat for five randomly selected candidates"):
        return False
    if text.startswith("supplementary check derived"):
        return False
    return True


def repeat_scope(module: str, section: str, question: str, note: str | None, item: str) -> str:
    blob = " ".join([section or "", question or "", note or "", item or ""]).lower()
    if note and "five randomly selected candidates" in note.lower():
        return "candidate"
    if module == "regular" and section.startswith("A - Previous batch"):
        return "candidate"
    if "each living room" in blob or "this living room" in blob or "each residential room" in blob:
        return "room"
    if "academic room" in blob and "each" in blob:
        return "room"
    if "each proposed trade" in blob or "domain 1" in blob or "domain 2" in blob:
        return "trade" if "trade" in blob else "centre"
    if module == "residential_dd":
        return "facility"
    if module == "per":
        return "scheme"
    return "centre"


def calculation_rule(standard: str, unit: str | None, hold: bool) -> tuple[str, float | None, str]:
    text = standard.lower()
    if hold:
        return "pending_standard", None, "minimum"
    if "10 sq" in text and ("candidate" in text or "capacity" in text or "trainee" in text):
        return "capacity_x_10_sqft", None, "minimum"
    if "25 sq" in text:
        return "room_area_div_25", None, "minimum"
    match = re.search(r"(?:minimum|at least|not less than|required)\s+(\d+(?:\.\d+)?)", text)
    if match and unit:
        return "minimum", float(match.group(1)), "minimum"
    match = re.search(r"(\d+(?:\.\d+)?)\s*(?:sq\.?\s*ft|sqft)", text)
    if match and unit in {"sq_ft", None}:
        return "minimum", float(match.group(1)), "minimum"
    return "qualitative" if not unit else "recorded_actual", None, "minimum"


def selection_options(response: str, standard: str) -> list[str]:
    lower = (response or "").lower()
    if "rcc" in lower or "rcc" in standard.lower():
        return ["RCC", "Non-RCC"]
    if lower.startswith("pass / fail"):
        return ["Pass", "Fail", "N/A"]
    if "theory room" in standard.lower():
        return [
            "Theory room",
            "Combined theory/domain lab",
            "Theory room for multiple domains",
            "Domain lab",
        ]
    return []


def section_code(index: int) -> str:
    return f"S{index:02d}"


def build_master(ws, meta: dict) -> dict:
    sections: list[dict] = []
    section_index: dict[str, str] = {}
    parameters: list[dict] = []
    for row in ws.iter_rows(min_row=7, values_only=True):
        checklist_id = row[1]
        if not checklist_id:
            continue
        section_name = str(row[3] or "").strip()
        if section_name not in section_index:
            code = section_code(len(section_index) + 1)
            section_index[section_name] = code
            sections.append(
                {
                    "code": code,
                    "name_en": section_name,
                    "name_mr": section_name,
                    "source_clause": str(row[2] or meta["sf"]),
                    "default_scope": meta["default_scope"],
                }
            )
        question_en, question_mr = split_bilingual(row[5])
        standard_en, standard_mr = split_bilingual(row[6])
        response = str(row[7] or "").strip()
        note = None if row[9] in (None, "") else str(row[9]).strip()
        mapped = response_meta(response)
        hold = scoring_hold(note)
        rule, required, comparator = calculation_rule(standard_en, mapped["measurement_unit"], hold)
        scope = repeat_scope(meta["inspection_type"], section_name, question_en, note, str(row[4] or ""))
        applicability = "always"
        if meta["inspection_type"] == "residential_dd" or section_name.startswith("I - Residential"):
            applicability = "residential"
        parameters.append(
            {
                "code": str(checklist_id).strip(),
                "checklist_id": str(checklist_id).strip(),
                "section_code": section_index[section_name],
                "section": section_name,
                "item_number": str(row[4] or "").strip(),
                "sf_number": str(row[2] or meta["sf"]).strip(),
                "question_en": question_en,
                "question_mr": question_mr or question_en,
                "description_en": question_en,
                "description_mr": question_mr or question_en,
                "required_standard": standard_en,
                "required_standard_en": standard_en,
                "required_standard_mr": standard_mr or standard_en,
                "response_type": mapped["response_type"],
                "answer_type": mapped["answer_type"],
                "allows_na": mapped["allows_na"],
                "allows_partial": mapped["allows_partial"],
                "negative_question": mapped["negative_question"],
                "requires_details": mapped["requires_details"],
                "requires_yes_no": mapped["requires_yes_no"],
                "selection_options": selection_options(response, standard_en),
                "measurement_unit": mapped["measurement_unit"],
                "calculation_rule": rule if mapped["answer_type"] == "measurement" else "qualitative",
                "comparator": comparator,
                "required_measurement": required,
                "scope": scope,
                "applicability_rule": applicability,
                "applicability_criteria": applicability,
                "requirement_level": meta["requirement_level"] if scope != "candidate" else "candidate",
                "repeat_scope": scope,
                "source_status": "excel_master",
                "source_document": "DDUGKY_2_0_Final_Inspection_Question_Master",
                "source_clause": str(row[2] or meta["sf"]).strip(),
                "source_page": str(row[8] or "").strip(),
                "source_note": note,
                "scoring_hold": hold,
                "verification_status": "source_discrepancy" if hold else "imported",
                "evidence_requirement": None,
                "mandatory_readiness": False,
                "master_version": meta["version"],
                "inspection_type": meta["inspection_type"],
                "enabled": True,
                "sort_order": len(parameters) + 1,
            }
        )
    if len(parameters) != meta["expected"]:
        raise SystemExit(f"{meta['sheet']} expected {meta['expected']} rows, found {len(parameters)}")
    return {
        "checklist": meta["checklist"],
        "full_name": meta["full_name"],
        "version": meta["version"],
        "inspection_type": meta["inspection_type"],
        "sf_number": meta["sf"],
        "default_language": "bilingual",
        "entry_count": len(parameters),
        "sections": sections,
        "parameters": parameters,
        "documents": [],
    }


def main() -> None:
    xlsx = Path(sys.argv[1]) if len(sys.argv) > 1 else DEFAULT_XLSX
    wb = openpyxl.load_workbook(xlsx, data_only=True)
    OUT_DIR.mkdir(parents=True, exist_ok=True)
    total = 0
    ids: list[str] = []
    for meta in SHEETS:
        master = build_master(wb[meta["sheet"]], meta)
        path = OUT_DIR / meta["file"]
        path.write_text(json.dumps(master, ensure_ascii=False, indent=2), encoding="utf-8")
        total += master["entry_count"]
        ids.extend(row["code"] for row in master["parameters"])
        print(f"{meta['file']}: {master['entry_count']}")
    if total != 565 or len(set(ids)) != 565:
        raise SystemExit(f"Master totals invalid: {total} rows, {len(set(ids))} unique IDs")
    print("total", total)


if __name__ == "__main__":
    main()
