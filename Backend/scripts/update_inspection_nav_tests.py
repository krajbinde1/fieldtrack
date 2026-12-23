from pathlib import Path

LABELS = [
    "Inspection Dashboard",
    "Checklist A – Internal Quality Inspection",
    "Checklist B – DDU-GKY 2.0 Maharashtra Compliance",
    "Inspection History",
    "Compliance Scorecards",
    "Corrective Actions",
    "Inspection Reports",
]

files = [
    Path(r"C:\Projects\ParamFieldtrack\Backend\tests\Feature\AdminCenterContextTest.php"),
    Path(r"C:\Projects\ParamFieldtrack\Backend\tests\Feature\CoordinatorCenterNavigationTest.php"),
]

needle = "'Team-wise Tasks'"
insert = needle + ",\n            " + ",\n            ".join(f"'{label}'" for label in LABELS)

for path in files:
    text = path.read_text(encoding="utf-8")
    if "Inspection Dashboard" in text:
        print(f"already updated {path.name}")
        continue
    text = text.replace(needle, insert)
    # helper arrays that end with adminTaskSidebarLabels or taskSidebarLabels
    text = text.replace("...adminTaskSidebarLabels(),\n    ];", "...adminTaskSidebarLabels(),\n        ...inspectionSidebarLabels(),\n    ];")
    text = text.replace("...taskSidebarLabels(),\n    ];", "...taskSidebarLabels(),\n        ...inspectionSidebarLabels(),\n    ];")
    if "function inspectionSidebarLabels" not in text:
        helper = """
function inspectionSidebarLabels(): array
{
    return [
        'Inspection Dashboard',
        'Checklist A – Internal Quality Inspection',
        'Checklist B – DDU-GKY 2.0 Maharashtra Compliance',
        'Inspection History',
        'Compliance Scorecards',
        'Corrective Actions',
        'Inspection Reports',
    ];
}

"""
        text = text.replace("function coordinatorSidebarLabels", helper + "function coordinatorSidebarLabels")
        text = text.replace("function centerContextNavLabels", helper + "function centerContextNavLabels")
    # spread helpers into canonical lists that unpack task labels
    text = text.replace("[...mainSidebarLabels(), ...taskSidebarLabels()]", "[...mainSidebarLabels(), ...taskSidebarLabels(), ...inspectionSidebarLabels()]")
    text = text.replace("[...centerSidebarLabels(), ...taskSidebarLabels()]", "[...centerSidebarLabels(), ...taskSidebarLabels(), ...inspectionSidebarLabels()]")
    text = text.replace("[...mainSidebarLabels(), ...financeReportSidebarLabels(), ...taskSidebarLabels()]", "[...mainSidebarLabels(), ...financeReportSidebarLabels(), ...taskSidebarLabels(), ...inspectionSidebarLabels()]")
    text = text.replace("[...centerSidebarLabels(), ...financeReportSidebarLabels(), ...taskSidebarLabels()]", "[...centerSidebarLabels(), ...financeReportSidebarLabels(), ...taskSidebarLabels(), ...inspectionSidebarLabels()]")
    path.write_text(text, encoding="utf-8")
    print(f"updated {path.name}")
