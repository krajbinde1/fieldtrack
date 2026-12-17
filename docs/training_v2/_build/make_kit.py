# -*- coding: utf-8 -*-
"""Build SkillNexus ERP Training Kit V2. Documentation only."""
from __future__ import annotations

import json
import shutil
from pathlib import Path

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor
from openpyxl import Workbook
from openpyxl.styles import Alignment, Font, PatternFill, Border, Side
from PIL import Image, ImageDraw, ImageFont
from pptx import Presentation
from pptx.dml.color import RGBColor as PptColor
from pptx.enum.text import PP_ALIGN
from pptx.util import Cm as PptCm, Emu, Pt as PptPt

ROOT = Path(r"C:\Projects\ParamFieldtrack\docs\training_v2")
SHOTS = ROOT / "08_Actual_Screenshots"
BRAND = Path(r"C:\Projects\ParamFieldtrack\branding\SkillNexus_Official_Branding_Kit")
NAVY = RGBColor(0x0B, 0x2D, 0x6B)
BLUE = RGBColor(0x0D, 0x6E, 0xFD)
TEAL = RGBColor(0x00, 0xC2, 0xA8)
INK = RGBColor(0x1F, 0x29, 0x37)

EXAMPLES = json.loads((ROOT / "calculator_examples.json").read_text(encoding="utf-8"))


def set_run_font(run, size=11, bold=False, color=INK, marathi=False):
    run.bold = bold
    run.font.size = Pt(size)
    run.font.color.rgb = color
    run.font.name = "Poppins"
    r = run._element
    rpr = r.get_or_add_rPr()
    fonts = rpr.find(qn("w:rFonts"))
    if fonts is None:
        fonts = rpr.makeelement(qn("w:rFonts"), {})
        rpr.append(fonts)
    fonts.set(qn("w:ascii"), "Poppins")
    fonts.set(qn("w:hAnsi"), "Poppins")
    fonts.set(qn("w:cs"), "Nirmala UI")
    fonts.set(qn("w:eastAsia"), "Nirmala UI")


def new_doc(marathi=False):
    doc = Document()
    section = doc.sections[0]
    section.page_width = Cm(21.0)
    section.page_height = Cm(29.7)
    section.left_margin = Cm(1.6)
    section.right_margin = Cm(1.6)
    section.top_margin = Cm(1.5)
    section.bottom_margin = Cm(1.5)
    style = doc.styles["Normal"]
    style.font.name = "Poppins"
    style.font.size = Pt(11)
    style._element.rPr.rFonts.set(qn("w:cs"), "Nirmala UI")
    footer = section.footer.paragraphs[0]
    footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = footer.add_run("SkillNexus ERP  ·  Everything in One Ecosystem.  ·  Codevizor Technologies Pvt. Ltd.")
    set_run_font(run, 8, color=NAVY)
    return doc


def add_p(doc, text, size=11, bold=False, color=INK, space=6, center=False):
    p = doc.add_paragraph()
    p.paragraph_format.space_after = Pt(space)
    p.paragraph_format.space_before = Pt(0)
    if center:
        p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = p.add_run(text)
    set_run_font(run, size, bold, color)
    return p


def add_h(doc, text, level=1):
    sizes = {1: 18, 2: 14, 3: 12}
    add_p(doc, text, sizes[level], True, NAVY, 8)


def add_bullets(doc, items):
    for item in items:
        p = doc.add_paragraph()
        p.paragraph_format.left_indent = Cm(0.6)
        p.paragraph_format.space_after = Pt(3)
        run = p.add_run("•  " + item)
        set_run_font(run, 11)


def add_table(doc, headers, rows):
    table = doc.add_table(rows=1, cols=len(headers))
    table.style = "Table Grid"
    for i, header in enumerate(headers):
        cell = table.rows[0].cells[i]
        cell.text = ""
        p = cell.paragraphs[0]
        run = p.add_run(header)
        set_run_font(run, 9, True, RGBColor(255, 255, 255))
        shade = cell._tc.get_or_add_tcPr()
        sh = shade.makeelement(qn("w:shd"), {qn("w:fill"): "0B2D6B", qn("w:val"): "clear"})
        shade.append(sh)
    for row in rows:
        cells = table.add_row().cells
        for i, value in enumerate(row):
            cells[i].text = ""
            run = cells[i].paragraphs[0].add_run(str(value))
            set_run_font(run, 8)
    for row in table.rows:
        tr_pr = row._tr.get_or_add_trPr()
        tr_pr.append(tr_pr.makeelement(qn("w:cantSplit"), {}))
    add_p(doc, "", 6)
    return table


def add_figure(doc, image, caption, callouts):
    path = SHOTS / image
    if not path.exists():
        add_p(doc, "Screenshot file was not available: " + image, 10, color=RGBColor(0xB4, 0x53, 0x09))
        return
    p = doc.add_paragraph()
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = p.add_run()
    run.add_picture(str(path), width=Cm(16.8))
    add_p(doc, caption, 9, True, NAVY, 3)
    for line in callouts:
        add_p(doc, line, 9, space=2)


def cover(doc, title, subtitle, lang):
    add_p(doc, "SkillNexus ERP", 22, True, NAVY, 2, True)
    add_p(doc, "Everything in One Ecosystem.", 12, False, BLUE, 2, True)
    add_p(doc, title, 18, True, NAVY, 4, True)
    add_p(doc, subtitle, 12, False, INK, 4, True)
    add_p(doc, "Integrated Skill Development & Workforce Management System", 11, False, INK, 2, True)
    add_p(doc, "Codevizor Technologies Pvt. Ltd.", 11, True, TEAL, 8, True)
    note = (
        "प्रशिक्षण आवृत्ती 2  ·  स्रोत कमिट 6b534d1  ·  अनुप्रयोग आवृत्ती 1.0.12+21"
        if lang == "mr"
        else "Training Kit V2  ·  Source commit 6b534d1  ·  Application version 1.0.12+21"
    )
    add_p(doc, note, 9, False, INK, 8, True)
    add_p(
        doc,
        "Demonstration data only. This manual does not contain passwords, bank accounts, Aadhaar numbers, or production records."
        if lang == "en"
        else "ही माहिती फक्त नमुना प्रशिक्षणासाठी आहे. यात पासवर्ड, बँक खाते, आधार क्रमांक किंवा उत्पादन नोंदी नाहीत.",
        9,
    )


def save(doc, path: Path):
    path.parent.mkdir(parents=True, exist_ok=True)
    doc.save(path)


def payroll_examples_table():
    labels = [
        ("full_28", "Full attendance, 28 days"),
        ("full_29", "Full attendance, 29 days"),
        ("full_30", "Full attendance, 30 days"),
        ("full_31", "Full attendance, 31 days"),
        ("one_absent_30", "One absence, 30 days"),
        ("one_half_30", "One half day, 30 days"),
        ("paid_leave_30", "One paid leave, 30 days"),
        ("unpaid_leave_30", "One unpaid leave, 30 days"),
        ("paid_holiday_30", "One paid holiday, 30 days"),
        ("mid_join_31", "Joined on day 16 of 31"),
        ("mid_exit_31", "Exited on day 15 of 31"),
        ("mid_revision_30", "Revision on day 16 of 30"),
        ("advance_30", "Advance recovery 2000"),
        ("configured_statutory_30", "Configured PF 1800"),
    ]
    rows = []
    for key, label in labels:
        row = EXAMPLES[key]
        rows.append([
            label,
            row["calendar_days"],
            row["payable_days"],
            row["earned_salary"],
            row["attendance_deduction"],
            row["statutory_deduction"],
            row["advance_recovery"],
            row["net_payable"],
        ])
    return rows


def build_complete(lang):
    doc = new_doc()
    en = lang == "en"
    cover(
        doc,
        "Complete User Manual" if en else "संपूर्ण वापरकर्ता पुस्तिका",
        "Web and mobile operations" if en else "वेब आणि मोबाइल कामकाज",
        lang,
    )
    add_h(doc, "How to use this manual" if en else "ही पुस्तिका कशी वापरावी")
    add_p(doc, "SkillNexus ERP is the product. The phone application name is SkillNexus. Param FieldTrack is not the product name. Salary slips still print the legal employer saved for that center." if en else "उत्पादनाचे नाव SkillNexus ERP आहे. फोनवरील अनुप्रयोगाचे नाव SkillNexus आहे. Param FieldTrack हे उत्पादन नाव नाही. पगार स्लिपवर त्या केंद्राचे कायदेशीर नियोक्ता नाव येते.")
    add_bullets(doc, [
        "Web address used in this training environment: the local SkillNexus ERP sign-in page." if en else "प्रशिक्षणात स्थानिक SkillNexus ERP साइन-इन पान वापरले आहे.",
        "Android package: com.codevizor.skillnexus. Version remains 1.0.12+21." if en else "अँड्रॉइड पॅकेज com.codevizor.skillnexus आहे. आवृत्ती 1.0.12+21 कायम आहे.",
        "Ask your administrator for your Login ID and password. Do not share them." if en else "लॉगिन आयडी आणि पासवर्ड प्रशासकाकडून घ्या. ते इतरांना देऊ नका.",
        "A recommended practice is a habit. A software rule stops the action if it is broken." if en else "शिफारस केलेली सवय आणि सॉफ्टवेअरने अडवलेला नियम वेगळे आहेत.",
    ])
    add_h(doc, "Sign in" if en else "साइन इन", 2)
    add_figure(
        doc,
        "web-login.png",
        "Figure 1. SkillNexus ERP sign-in. No role is signed in yet." if en else "आकृती 1. SkillNexus ERP साइन-इन. अद्याप कोणी साइन इन केलेले नाही.",
        [
            "1. Corporate logo and tagline Everything in One Ecosystem." if en else "1. अधिकृत लोगो आणि ब्रीदवाक्य Everything in One Ecosystem.",
            "2. Login ID. This is not always the same as the email address." if en else "2. Login ID. तो नेहमी ईमेल नसतो.",
            "3. Password. It is hidden. Use Show password only while you are alone." if en else "3. पासवर्ड दडलेला असतो. एकटे असाल तरच Show password वापरा.",
            "4. Sign In. After a correct Login ID and password the role dashboard opens." if en else "4. Sign In. योग्य माहिती दिल्यावर त्या भूमिकेचे डॅशबोर्ड उघडते.",
        ],
    )
    add_p(doc, "If the password must be changed, the application asks before the dashboard. Choose a password you have not used elsewhere. Web roles are Admin, Director, Center Coordinator, Center Manager, and Finance Team. Employees, including every staff designation, use the SkillNexus phone application." if en else "पासवर्ड बदलायचा असेल तर डॅशबोर्डपूर्वी अनुप्रयोग विचारतो. वेब भूमिका Admin, Director, Center Coordinator, Center Manager आणि Finance Team आहेत. सर्व कर्मचारी पदनामे SkillNexus फोन अनुप्रयोग वापरतात.")
    add_h(doc, "What each login can open" if en else "प्रत्येक लॉगिनला काय उघडता येते", 2)
    add_table(
        doc,
        ["Login role", "Where", "Main work"],
        [
            ["Admin", "Web", "Organization, people, devices, payroll settings, all centers"],
            ["Director", "Web and phone", "Assigned centers, final payroll and correction approval, tasks"],
            ["Center Coordinator", "Web and phone", "Verify payroll, start a manager correction, tasks"],
            ["Center Manager", "Web and phone", "Generate payroll, attendance, admissions, wallet, team"],
            ["Finance Team", "Web only", "Record salary and expense payments. No phone login"],
            ["Employee", "Phone", "Own attendance, leave, tasks, expenses, own salary"],
        ],
    )
    add_p(doc, "Project Manager remains on some older records and is not offered when a new user is created. Food and hostel screens are not registered, even for the Food & Hostel Supervisor designation." if en else "Project Manager जुन्या नोंदींवर दिसू शकतो, पण नवीन वापरकर्ता तयार करताना तो दिला जात नाही. Food & Hostel Supervisor साठी अन्न किंवा वसतिगृह पाने तयार केलेली नाहीत.")
    add_h(doc, "Signed-in web dashboards" if en else "साइन इन केलेली वेब डॅशबोर्डे", 2)
    add_figure(
        doc,
        "web-admin-dashboard.png",
        "Figure 2. Admin, Main Admin Dashboard. Path: sign in as Admin." if en else "आकृती 2. Admin चे Main Admin Dashboard.",
        [
            "1. Total Centers and Total Employees for the whole organization." if en else "1. संपूर्ण संस्थेची केंद्रे आणि कर्मचारी.",
            "2. Center-wise confirmed admissions. This demonstration shows Demo Center and Other Center." if en else "2. केंद्रनिहाय पुष्टी झालेले प्रवेश. नमुना: Demo Center आणि Other Center.",
            "3. Center Wallet summary. Payroll salary is not this petty-cash wallet." if en else "3. Center Wallet सारांश. पगार या पेट्टी कॅश वॉलेटमध्ये येत नाही.",
        ],
    )
    add_figure(
        doc,
        "web-director-dashboard.png",
        "Figure 3. Director Dashboard for assigned centers only." if en else "आकृती 3. Director Dashboard फक्त नियुक्त केंद्रांसाठी.",
        [
            "1. This director sees 1 center, not every center in the organization." if en else "1. या संचालकास संस्थेतील सर्व केंद्रे दिसत नाहीत, फक्त 1 नियुक्त केंद्र दिसते.",
            "2. Tasks: My Tasks, Assign Task, Assigned Tasks." if en else "2. Tasks: My Tasks, Assign Task, Assigned Tasks.",
            "3. Payroll and Payroll Reports are available. Payment is still done by Finance Team." if en else "3. Payroll आणि Payroll Reports उपलब्ध. पेमेंट Finance Team करते.",
        ],
    )
    add_figure(
        doc,
        "web-coordinator-dashboard.png",
        "Figure 4. Coordinator Dashboard." if en else "आकृती 4. Coordinator Dashboard.",
        [
            "1. Admission Target Performance counts confirmed admissions only." if en else "1. Admission Target Performance मध्ये फक्त पुष्टी झालेले प्रवेश मोजले जातात.",
            "2. The coordinator verifies a salary sheet. The coordinator does not generate it and does not pay it." if en else "2. समन्वयक पगार पत्रक तपासतो. तो तयार करत नाही आणि पैसे देत नाही.",
        ],
    )
    add_figure(
        doc,
        "web-manager-dashboard.png",
        "Figure 5. Center Manager Dashboard, populated with demonstration activity." if en else "आकृती 5. Center Manager Dashboard, नमुन्यातील कामासह.",
        [
            "1. Center Wallet is shown first because the manager watches petty cash." if en else "1. Center Wallet आधी दिसते, कारण व्यवस्थापक पेट्टी कॅश पाहतो.",
            "2. Mobilizer tracking is empty until a mobilizer has punched in." if en else "2. मोबिलायझरने Punch In केल्याशिवाय Mobilizer tracking रिकामी असते.",
            "3. One demonstration admission is waiting. Pending expense approvals shows 1." if en else "3. एक नमुना प्रवेश प्रतीक्षेत आहे. Pending expense approvals मध्ये 1 दिसते.",
            "4. Open route tracking opens the route screen. It does not start GPS by itself." if en else "4. Open route tracking मार्ग पान उघडते. ते स्वतः GPS सुरू करत नाही.",
        ],
    )
    add_figure(
        doc,
        "web-finance-dashboard.png",
        "Figure 6. Finance Team dashboard. This account cannot sign in on the phone." if en else "आकृती 6. Finance Team डॅशबोर्ड. हे खाते फोनवर साइन इन होत नाही.",
        [
            "1. Menu is limited to Payroll, Assigned Centers, Payroll Reports, Expenses, and Payment Reports." if en else "1. मेनू मर्यादित आहे: Payroll, Assigned Centers, Payroll Reports, Expenses, Payment Reports.",
            "2. Pending payment is zero here because the demonstration November salary was already recorded as paid." if en else "2. नमुना नोव्हेंबर पगार आधीच नोंदवला गेल्यामुळे Pending payment शून्य आहे.",
            "3. Recording a payment in SkillNexus does not send money from a bank." if en else "3. SkillNexus मध्ये पेमेंट नोंदवणे म्हणजे बँकेतून पैसे जाणे नव्हे.",
        ],
    )
    add_h(doc, "Daily, weekly, and monthly rhythm" if en else "दैनंदिन, साप्ताहिक आणि मासिक लय")
    add_table(
        doc,
        ["When", "Employee", "Center Manager", "Coordinator", "Director", "Finance"],
        [
            ["Daily", "Punch in and out", "Review attendance and routes", "Review exceptions", "Review alerts", "Pay approved items"],
            ["Weekly", "Submit expenses and admissions", "Approve team items", "Check target progress", "Review pending tasks", "Reconcile payments"],
            ["Monthly", "Check own slip", "Generate salary sheet", "Verify the sheet", "Final approval", "Record salary payment"],
        ],
    )
    add_h(doc, "Modules that exist today" if en else "आज अस्तित्वात असलेले विभाग")
    add_bullets(doc, [
        "Login, password change, profile, and device binding for phone roles.",
        "Organization: centers, schemes or projects, and team users.",
        "Attendance, employee routes, active routes, live tracking, and route playback.",
        "Leave, admissions, admission targets, tasks, and field activity.",
        "Expenses, expense approval, expense payment, Center Wallet, ledger, and reversals.",
        "Payroll settings, salary configuration, attendance correction, salary sheet, payments, advance, recovery, and full and final settlement.",
        "Fifteen payroll reports, payment reports, wallet reports, and the notification inbox.",
    ] if en else [
        "लॉगिन, पासवर्ड बदल, प्रोफाइल आणि फोन भूमिकांसाठी डिव्हाइस बंधन.",
        "संस्था: केंद्रे, योजना किंवा प्रकल्प, आणि टीम वापरकर्ते.",
        "हजेरी, कर्मचारी मार्ग, सक्रिय मार्ग, थेट ट्रॅकिंग आणि मार्ग प्लेबॅक.",
        "रजा, प्रवेश, प्रवेश लक्ष्य, कामे आणि फील्ड अ‍ॅक्टिव्हिटी.",
        "खर्च, मंजुरी, खर्च पेमेंट, Center Wallet, लेजर आणि रिव्हर्सल.",
        "पगार सेटिंग, पगार रचना, हजेरी दुरुस्ती, पगार पत्रक, पेमेंट, अ‍ॅडव्हान्स, वसुली आणि फुल अँड फायनल.",
        "पंधरा पगार अहवाल, पेमेंट अहवाल, वॉलेट अहवाल आणि सूचना पेटी.",
    ])
    add_p(doc, "Phone screenshots were not captured. No Android phone or emulator was connected, and this training task did not build an APK. Do not treat a web picture as a phone screen." if en else "फोनचे स्क्रीनशॉट काढलेले नाहीत. अँड्रॉइड फोन किंवा एम्युलेटर जोडलेला नव्हता आणि APK तयार केलेला नाही. वेब चित्राला फोन स्क्रीन समजू नका.")
    save(doc, ROOT / "01_Complete_User_Manuals" / f"SkillNexus ERP Complete User Manual - {'English' if en else 'Marathi'}.docx")


def build_payroll(lang):
    doc = new_doc()
    en = lang == "en"
    cover(doc, "Payroll Training Manual" if en else "पगार प्रशिक्षण पुस्तिका", "Phase 1 and Phase 1B" if en else "टप्पा 1 आणि टप्पा 1B", lang)
    add_h(doc, "Separation from Center Wallet" if en else "Center Wallet पासून वेगळेपण")
    add_p(doc, "Payroll pays salaries, advances, and full-and-final settlements. Center Wallet is petty cash for field expenses. A salary payment never increases or reduces the Center Wallet. A wallet reversal never changes a salary slip." if en else "पगार, अ‍ॅडव्हान्स आणि फुल अँड फायनल सेटलमेंट Payroll मध्ये येतात. Center Wallet हे फील्ड खर्चासाठी पेट्टी कॅश आहे. पगार पेमेंटने वॉलेट बदलत नाही. वॉलेट रिव्हर्सलने पगार स्लिप बदलत नाही.")
    add_h(doc, "Who may do what" if en else "कोण काय करू शकते", 2)
    add_table(
        doc,
        ["Action", "Who the software allows"],
        [
            ["Change center payroll settings and employee salary", "Admin or Director"],
            ["Change salary", "Not the Center Manager"],
            ["Generate and submit the monthly sheet", "Center Manager. Admin can also generate."],
            ["Verify the sheet", "Center Coordinator"],
            ["Final approval, rejection, return, or reopen", "Director"],
            ["Record salary, advance, or settlement payment", "Finance Team"],
            ["See own slip, request advance", "The employee, for that employee only"],
        ],
    )
    add_h(doc, "Center payroll settings" if en else "केंद्र पगार सेटिंग")
    add_bullets(doc, [
        "Simple Salary Structure stores one monthly gross amount.",
        "Professional Salary Structure stores Basic, HRA, special allowance, conveyance, and other allowances. Their total must equal the monthly gross or the software refuses to save.",
        "Calculation method is Actual Calendar Days. A full eligible month with no unpaid time pays the configured monthly salary exactly, whether the month has 28, 29, 30, or 31 days.",
        "Weekly Off is chosen by weekday. Sunday is weekday 0. A weekly off is paid. It is not an absence.",
        "Holiday Calendar stores a name, a date, and whether that holiday is paid.",
        "Legal employer name, address, contact, and registration print on the salary slip. SkillNexus, SkillNexus ERP, and Param FieldTrack are rejected as the employer name.",
        "Salary slip preview is available from the payroll line after the sheet exists.",
        "Configured PF, ESIC, Professional Tax, or TDS amounts are copied only when an administrator enters them. The software does not calculate statutory rates and the slip is not a legal compliance certificate.",
    ] if en else [
        "Simple Salary Structure मध्ये एक मासिक एकूण रक्कम असते.",
        "Professional Salary Structure मध्ये Basic, HRA, special allowance, conveyance आणि other allowances असतात. त्यांची बेरीज मासिक एकूणाइतकी नसेल तर जतन होत नाही.",
        "हिशोब Actual Calendar Days ने होतो. न भरलेला दिवस नसेल तर 28, 29, 30 किंवा 31 दिवसांच्या महिन्यात पूर्ण नियुक्त महिना नेमका मासिक पगार देतो.",
        "Weekly Off निवडलेला वार असतो. रविवार हा 0 आहे. साप्ताहिक सुट्टीला पगार मिळतो. ती गैरहजेरी नाही.",
        "Holiday Calendar मध्ये नाव, तारीख आणि सुट्टी सशुल्क आहे का हे असते.",
        "कायदेशीर नियोक्ता नाव, पत्ता, संपर्क आणि नोंदणी पगार स्लिपवर येते. SkillNexus, SkillNexus ERP आणि Param FieldTrack नियोक्ता म्हणून नाकारले जातात.",
        "पगार पत्रक तयार झाल्यावर ओळीवरून Salary slip preview पाहता येते.",
        "PF, ESIC, Professional Tax किंवा TDS फक्त प्रशासकाने टाकलेली रक्कम असल्यास वापरले जाते. सॉफ्टवेअर कायदेशीर दर काढत नाही आणि स्लिप अनुपालन प्रमाणपत्र नाही.",
    ])
    add_h(doc, "Employee salary" if en else "कर्मचारी पगार")
    add_p(doc, "Salary is edited from the employee salary area by an Admin or Director. The Center Manager can see payroll for the center and can generate the sheet, but the software blocks a Center Manager from changing a configured salary. Each change has an effective date. A later date is a revision and needs a reason. Bank details are entered twice and must match. Only Admin, Director, and Finance Team can see the full bank account. Training materials do not print account numbers." if en else "पगार Admin किंवा Director बदलतो. Center Manager पत्रक तयार करू शकतो, पण ठरलेला पगार बदलू शकत नाही. प्रत्येक बदलाची प्रभावी तारीख असते. नंतरची तारीख म्हणजे पुनरीक्षण, आणि कारण आवश्यक आहे. बँक खाते दोनदा टाकावे आणि जुळले पाहिजे. पूर्ण खाते फक्त Admin, Director आणि Finance Team पाहू शकतात. प्रशिक्षण साहित्यात खाते क्रमांक नाही.")
    add_h(doc, "Worked examples" if en else "सोडवलेली उदाहरणे")
    add_p(doc, "These figures were produced by the application payroll calculator for a synthetic monthly gross of ₹31,000.00. Sunday is the weekly off. They are not production salaries." if en else "हे आकडे अनुप्रयोगाच्या पगार गणकानुसार काढले आहेत. नमुना मासिक पगार ₹31,000.00 आहे. रविवार साप्ताहिक सुट्टी आहे. हे उत्पादन पगार नाहीत.")
    add_table(
        doc,
        ["Example", "Days", "Payable", "Earned", "Cut", "Statutory", "Advance", "Net"],
        payroll_examples_table(),
    )
    add_p(doc, "Read the examples this way. A full month pays ₹31,000.00 exactly. One absence in a 30-day month removes one day: earned ₹29,966.67 and the same amount is the net when nothing else is deducted. One half day removes half a day: net ₹30,483.33. Paid leave and a paid holiday stay at ₹31,000.00. Unpaid leave matches one absence. Joining on 16 December 2026 pays ₹16,000.00 for 16 eligible days, and the days before joining are not marked absent. Leaving on 15 December pays ₹15,000.00. A revision from ₹30,000.00 to ₹33,000.00 on 16 November pays ₹15,000.00 plus ₹16,500.00, net ₹31,500.00. The latest monthly gross shown on that result is ₹33,000.00. A scheduled recovery of ₹2,000.00 from an available ₹5,000.00 reduces the net to ₹29,000.00. A configured employee PF of ₹1,800.00 on a full month reduces the net to ₹29,200.00. That PF figure is an entered amount, not a statutory calculation." if en else "पूर्ण महिना नेमका ₹31,000.00 देतो. 30 दिवसांत एक गैरहजेरी काढली की मिळकत ₹29,966.67 होते. एक अर्धा दिवस काढला की निव्वळ ₹30,483.33. सशुल्क रजा आणि सशुल्क सुट्टी ₹31,000.00 ठेवतात. विनापगारी रजा एका गैरहजेरीसारखी असते. 16 डिसेंबरला रुजू झाल्यास 16 दिवसांसाठी ₹16,000.00 मिळतात. रुजू होण्यापूर्वीचे दिवस गैरहजेरी नाहीत. 15 डिसेंबर शेवटचा कामाचा दिवस असल्यास ₹15,000.00 मिळतात. 16 नोव्हेंबरला ₹30,000.00 वरून ₹33,000.00 केल्यास ₹15,000.00 अधिक ₹16,500.00, निव्वळ ₹31,500.00. ₹2,000.00 अ‍ॅडव्हान्स वसुलीने निव्वळ ₹29,000.00 होते. पूर्ण महिन्यातील ₹1,800.00 कॉन्फिगर केलेला PF निव्वळ ₹29,200.00 करतो. तो कायदेशीर दर नाही.")
    add_h(doc, "Attendance correction" if en else "हजेरी दुरुस्ती")
    add_bullets(doc, [
        "The form asks for the employee, a completed attendance date, the original status and punch times, the requested status, corrected times, a reason, and optional evidence.",
        "A Center Manager submits a correction for an employee. The software sets it to pending coordinator.",
        "The Center Coordinator must approve it before the Director. A rejection needs a reason.",
        "A Center Manager cannot submit a personal correction. The Center Coordinator starts that request, and it goes directly to the Director.",
        "Nobody can approve a correction they requested, and nobody can approve their own attendance.",
        "If the center has no active coordinator, the software will not accept the correction.",
        "The original attendance stays unchanged until the Director approves.",
    ] if en else [
        "फॉर्ममध्ये कर्मचारी, पूर्ण झालेली हजेरी तारीख, मूळ स्थिती आणि पंच वेळ, मागितलेली स्थिती, दुरुस्त वेळ, कारण आणि पर्यायी पुरावा विचारला जातो.",
        "Center Manager कर्मचाऱ्यासाठी दुरुस्ती पाठवतो. स्थिती pending coordinator होते.",
        "Center Coordinator ने आधी मंजूर केले पाहिजे, नंतर Director. नकारास कारण हवे.",
        "Center Manager स्वतःची दुरुस्ती पाठवू शकत नाही. Center Coordinator ती सुरू करतो आणि ती थेट Director कडे जाते.",
        "कोणीही स्वतःची किंवा स्वतः पाठवलेली दुरुस्ती मंजूर करू शकत नाही.",
        "केंद्रात सक्रिय समन्वयक नसेल तर दुरुस्ती स्वीकारली जात नाही.",
        "Director मंजूर करेपर्यंत मूळ हजेरी बदलत नाही.",
    ])
    add_h(doc, "Monthly payroll" if en else "मासिक पगार")
    add_figure(
        doc,
        "web-admin-payroll-november.png",
        "Figure. Payroll Management for Demo Center, November 2026, signed in as Admin." if en else "आकृती. Admin म्हणून Demo Center, नोव्हेंबर 2026, Payroll Management.",
        [
            "1. Section links: settings, salary, bank, holidays, correction, generate, approvals, payments, advance, ledger, settlement, history, reports." if en else "1. विभाग दुवे: सेटिंग, पगार, बँक, सुट्ट्या, दुरुस्ती, तयार करणे, मंजुरी, पेमेंट, अ‍ॅडव्हान्स, लेजर, सेटलमेंट, इतिहास, अहवाल.",
            "2. Center Demo Center, month 11, year 2026. December would not show this paid sheet." if en else "2. केंद्र Demo Center, महिना 11, वर्ष 2026. डिसेंबरमध्ये हे भरलेले पत्रक दिसणार नाही.",
            "3. Demonstration net payable 15390.00. One salary was configured. Pending corrections and approvals are zero." if en else "3. नमुना निव्वळ 15390.00. एक पगार ठरलेला होता. दुरुस्ती आणि मंजुरी शून्य आहेत.",
        ],
    )
    add_p(doc, "The Center Manager selects the center, month, and year, reviews attendance, and generates a draft. Missing salary configuration or a pending attendance correction must be resolved before a reliable sheet can be submitted. The manager submits the draft. The coordinator verifies it. The director gives final approval, and the sheet locks. The person who submitted it cannot approve it." if en else "Center Manager केंद्र, महिना आणि वर्ष निवडतो, हजेरी पाहतो आणि मसुदा तयार करतो. पगार रचना किंवा प्रलंबित हजेरी दुरुस्ती आधी सोडवावी. व्यवस्थापक मसुदा पाठवतो. समन्वयक तपासतो. संचालक अंतिम मंजुरी देतो आणि पत्रक कुलूपबंद होते. ज्याने पाठवले तो मंजूर करू शकत नाही.")
    add_h(doc, "Salary payment" if en else "पगार पेमेंट")
    add_figure(
        doc,
        "web-admin-salary-payments.png",
        "Figure. Salary Payments for the demonstration November sheet. Employer: Param Social Foundation. Structure: simple." if en else "आकृती. नमुना नोव्हेंबर पत्रकाचे Salary Payments. नियोक्ता Param Social Foundation. रचना simple.",
        [
            "1. The line shows Demo Mobilizer, payable days 28.50, attendance deduction 900.00, net 15390.00, payment status paid." if en else "1. Demo Mobilizer, देय दिवस 28.50, हजेरी कपात 900.00, निव्वळ 15390.00, स्थिती paid.",
            "2. PDF and Excel are the downloads for this sheet. Slip preview opens the slip." if en else "2. PDF आणि Excel हे पत्रकाचे डाउनलोड आहेत. Slip preview स्लिप उघडते.",
            "3. Payment mode choices are NEFT, RTGS, IMPS, Bank transfer, Cash, and Other. A bank mode needs a reference. The date is the recording date." if en else "3. पेमेंट प्रकार NEFT, RTGS, IMPS, Bank transfer, Cash आणि Other. बँक प्रकाराला संदर्भ हवा. तारीख नोंदीची तारीख आहे.",
        ],
    )
    add_p(doc, "Finance pays one employee or a selected group. A partial amount leaves the line pending. The bank payment Excel is a file for the bank process. Uploading it or recording a UTR in SkillNexus does not move money. Keep the bank advice outside this training kit." if en else "Finance एकाला किंवा निवडलेल्या गटाला पैसे नोंदवते. अपूर्ण रक्कम प्रलंबित ठेवते. Bank Payment Excel बँक प्रक्रियेसाठी फाइल आहे. SkillNexus मध्ये UTR टाकणे म्हणजे पैसे हलणे नव्हे. बँक सल्ला या प्रशिक्षण संचाबाहेर ठेवा.")
    add_h(doc, "Reopen and reversal" if en else "पुन्हा उघडणे आणि रिव्हर्सल")
    add_p(doc, "A director may reopen only an approved sheet that has not been paid, and must enter a reason. The previous totals and lines are kept in the audit snapshot. The sheet returns to draft and must be submitted and approved again. If any line has a paid amount, the software refuses the reopen and directs the user to an authorized reversal. Finance requests a reversal with the original transaction, a reason, and evidence. The director authorizes it. Finance executes it. Advance recovery is reconciled in the advance ledger." if en else "संचालक फक्त न भरलेले मंजूर पत्रक कारण लिहून पुन्हा उघडू शकतो. जुने एकूण आणि ओळी ऑडिट स्नॅपशॉटमध्ये राहतात. पत्रक मसुदा होते आणि पुन्हा पाठवून मंजूर करावे लागते. एखाद्या ओळीवर भरलेली रक्कम असेल तर पुन्हा उघडणे नाकारले जाते आणि अधिकृत रिव्हर्सलकडे पाठवले जाते. Finance मूळ व्यवहार, कारण आणि पुराव्यासह रिव्हर्सल मागते. संचालक अधिकृत करतो. Finance ते पूर्ण करते. अ‍ॅडव्हान्स वसुली लेजरमध्ये जुळवली जाते.")
    add_h(doc, "Advance and full and final" if en else "अ‍ॅडव्हान्स आणि फुल अँड फायनल")
    add_bullets(doc, [
        "An employee requests an advance. Approval follows the payroll decision path for that request. Finance records the payment.",
        "Recovery can be the full balance or an installment from a chosen start month. The outstanding amount stays on the advance ledger.",
        "Automatic recovery takes the scheduled amount during payroll, but never more than the amount still payable that month.",
        "After a reversal, an authorized repayment can be recorded. It is not a second salary.",
        "Full and final uses the last working day, unpaid salary, earlier unpaid salary, allowed extra dues, outstanding advance, and allowed deductions.",
        "After approval, Finance records the payment and the settlement PDF can be produced. The employee is then made inactive. Historical slips and the settlement remain.",
    ] if en else [
        "कर्मचारी अ‍ॅडव्हान्स मागतो. मंजुरी त्या विनंतीच्या पगार मार्गाने होते. Finance पेमेंट नोंदवते.",
        "वसुली पूर्ण शिल्लक किंवा निवडलेल्या महिन्यापासून हप्ता असू शकते. शिल्लक अ‍ॅडव्हान्स लेजरवर राहते.",
        "आपोआप वसुली ठरलेली रक्कम घेते, पण त्या महिन्याच्या देय रकमेपेक्षा जास्त नाही.",
        "रिव्हर्सलनंतर अधिकृत परतफेड नोंदवता येते. तो दुसरा पगार नाही.",
        "फुल अँड फायनलमध्ये शेवटचा कामाचा दिवस, न भरलेला पगार, जुना न भरलेला पगार, परवानगी असलेली अतिरिक्त देय, शिल्लक अ‍ॅडव्हान्स आणि परवानगी असलेली कपात येते.",
        "मंजुरीनंतर Finance पेमेंट नोंदवते आणि सेटलमेंट PDF तयार होऊ शकते. कर्मचारी नंतर निष्क्रिय होतो. जुन्या स्लिप आणि सेटलमेंट राहतात.",
    ])
    add_h(doc, "The 15 payroll reports" if en else "15 पगार अहवाल")
    add_figure(
        doc,
        "web-admin-payroll-report.png",
        "Figure. Payroll Reports, Monthly Salary Register, demonstration row for November 2026." if en else "आकृती. Payroll Reports, Monthly Salary Register, नोव्हेंबर 2026 ची नमुना ओळ.",
        [
            "1. Report list starts with Monthly Salary Register." if en else "1. अहवाल यादी Monthly Salary Register पासून सुरू होते.",
            "2. Filters: center, employee, status or payment mode, month, year, and a date range." if en else "2. गाळणी: केंद्र, कर्मचारी, स्थिती किंवा पेमेंट प्रकार, महिना, वर्ष आणि तारीख श्रेणी.",
            "3. Columns in this report: Center, Employee, Code, Month, Gross, Earned, Deductions, Net, Status. Totals sit under the table." if en else "3. स्तंभ: Center, Employee, Code, Month, Gross, Earned, Deductions, Net, Status. एकूण तक्त्याखाली.",
            "4. PDF and Excel download the same filtered report. The demonstration row is Demo Center, Demo Mobilizer, E001, gross 18000.00, earned 17100.00, deductions 2610.00, net 15390.00, paid." if en else "4. PDF आणि Excel तीच गाळणी डाउनलोड करतात. नमुना ओळ: Demo Center, Demo Mobilizer, E001, gross 18000.00, earned 17100.00, deductions 2610.00, net 15390.00, paid.",
        ],
    )
    reports = [
        ("Monthly Salary Register", "Salary result for each employee line", "Center, employee, code, month, gross, earned, deductions, net, status", "Gross, earned, deductions, net"),
        ("Attendance and Payable Days", "How payable days were counted", "Center, employee, month, calendar days, payable days, present, absent, leave, status", "Payable days"),
        ("Salary Deductions", "Attendance, statutory, advance, and other cuts", "Employee and each deduction class", "Deduction totals"),
        ("Salary Payments", "Payments Finance has recorded", "Employee, amount, date, mode, status", "Amount paid"),
        ("Pending Salary Payments", "Approved salary not yet fully paid", "Employee, outstanding amount", "Outstanding"),
        ("Salary Advances", "Advance requests and their state", "Employee, state, outstanding", "Advance totals"),
        ("Advance Recovery", "Recovery posted from payroll or repayment", "Employee, month, amount", "Recovered"),
        ("Outstanding Advances", "Balance still to recover", "Employee, outstanding", "Outstanding"),
        ("Full and Final Settlement", "Exit settlements", "Employee, last working day, state", "Settlement amount"),
        ("Configured PF", "PF amounts an administrator entered", "Employee and configured amount", "Configured total"),
        ("Configured ESIC", "ESIC amounts an administrator entered", "Employee and configured amount", "Configured total"),
        ("Configured Professional Tax", "Professional tax amounts entered", "Employee and configured amount", "Configured total"),
        ("Configured TDS", "TDS amounts entered", "Employee and configured amount", "Configured total"),
        ("Payroll Approval History", "Submit, verify, approve, return, reject, reopen", "Action, user, time", "Count of actions"),
        ("Payroll Audit History", "Wider payroll audit, including settings and payments", "Action, user, time", "Count of actions"),
    ]
    add_table(doc, ["Report", "Purpose", "Main columns", "Totals"], reports)
    add_p(doc, "Admin, Director, Center Coordinator, Center Manager, and Finance Team can open reports for centers they are allowed to see. An employee does not open the center register. Finance has no phone login, so Finance uses this web page. The four statutory reports repeat the same warning: configured amounts only, not an automatic legal calculation." if en else "Admin, Director, Center Coordinator, Center Manager आणि Finance Team आपल्या परवानगीच्या केंद्रांचे अहवाल उघडू शकतात. कर्मचारी केंद्र रजिस्टर उघडत नाही. Finance फोन वापरत नाही, म्हणून हे वेब पान वापरते. चार वैधानिक अहवाल सांगतात की रक्कम फक्त कॉन्फिगर केलेली आहे, आपोआप कायदेशीर हिशोब नाही.")
    save(doc, ROOT / "04_Payroll_Training" / f"SkillNexus ERP Payroll Training Manual - {'English' if en else 'Marathi'}.docx")


def build_notifications(lang):
    doc = new_doc()
    en = lang == "en"
    cover(doc, "Notification Management" if en else "सूचना व्यवस्थापन", "In-app inbox and Android push" if en else "अ‍ॅपमधील पेटी आणि अँड्रॉइड पुश", lang)
    add_h(doc, "Two different places" if en else "दोन वेगळी ठिकाणे")
    add_p(doc, "The in-app inbox is inside SkillNexus after sign-in. Android push is the phone banner. They are not the same switch. If the person denies phone notifications, attendance, expenses, payroll, and the inbox still work." if en else "अ‍ॅपमधील पेटी साइन इन केल्यावर SkillNexus मध्ये असते. अँड्रॉइड पुश हा फोनवरील बॅनर आहे. दोन्ही एक स्विच नाही. फोन सूचना नाकारल्या तरी हजेरी, खर्च, पगार आणि पेटी चालू राहतात.")
    add_figure(
        doc,
        "web-finance-notifications.png",
        "Figure. Finance Team web inbox. Role: Finance Team. Path: the bell, then Notifications." if en else "आकृती. Finance Team ची वेब पेटी. मार्ग: घंटा, नंतर Notifications.",
        [
            "1. Title: Salary payment pending." if en else "1. शीर्षक: Salary payment pending.",
            "2. Body: An approved salary sheet is waiting for payment. No salary amount or bank detail is shown." if en else "2. मजकूर: मंजूर पगार पत्रक पेमेंटची वाट पाहत आहे. पगाराची रक्कम किंवा बँक तपशील नाही.",
            "3. Finance uses this web inbox. Finance has no mobile login and is not sent a phone push." if en else "3. Finance ही वेब पेटी वापरते. Finance ला मोबाइल लॉगिन नाही आणि फोन पुश जात नाही.",
        ],
    )
    add_h(doc, "Permission" if en else "परवानगी")
    add_bullets(doc, [
        "After a successful phone sign-in, SkillNexus asks for notification permission. It does not wait until route tracking starts.",
        "Granted: banners can appear when the phone and the channel allow them.",
        "Denied: the inbox remains. The notification list explains how to open phone settings.",
        "Permanently denied: Android will not ask again. The person opens Settings, Apps, SkillNexus, Notifications, and allows them.",
        "Each channel can also be silenced: Tasks, Expenses, Leave, Attendance, Payroll, and General. The expense channel id remains fieldtrack_expenses. The route-tracking foreground service channel fieldtrack_route_tracking is separate and is not a payroll channel.",
        "Ordinary messages are not marked urgent. Attendance and presence alerts use higher importance.",
    ] if en else [
        "फोनवर यशस्वी साइन इननंतर SkillNexus सूचना परवानगी मागते. ती मार्ग ट्रॅकिंग सुरू होईपर्यंत थांबत नाही.",
        "परवानगी दिली तर बॅनर येऊ शकतात, फोन आणि चॅनल परवानगी देत असतील तर.",
        "नकार दिला तरी पेटी राहते. यादी फोन सेटिंग कशी उघडायची ते सांगते.",
        "कायमचा नकार असल्यास Android पुन्हा विचारत नाही. Settings, Apps, SkillNexus, Notifications उघडून परवानगी द्या.",
        "प्रत्येक चॅनल बंद करता येतो: Tasks, Expenses, Leave, Attendance, Payroll आणि General. खर्च चॅनल आयडी fieldtrack_expenses कायम आहे. fieldtrack_route_tracking हा मार्ग सेवेचा वेगळा चॅनल आहे.",
        "सामान्य संदेश तातडीचे म्हणून चिन्हांकित होत नाहीत. हजेरी आणि उपस्थिती सूचनांना जास्त महत्त्व असते.",
    ])
    add_h(doc, "What was implemented" if en else "काय तयार केले आहे")
    add_table(
        doc,
        ["Area", "Events the software sends"],
        [
            ["Tasks", "Assignment and completion"],
            ["Expenses", "Submission, approval, rejection, payment"],
            ["Center Wallet", "Credit, reversal, low balance"],
            ["Attendance", "Mobilizer presence alerts"],
            ["Leave", "Submitted, approved, rejected"],
            ["Admissions", "Submitted, confirmed, rejected, reverted"],
            ["Admission targets", "A target was assigned"],
            ["Attendance correction", "Submitted, coordinator stage, director decision"],
            ["Payroll", "Submitted, waiting for coordinator, waiting for director, approved, rejected, returned"],
            ["Salary", "Payment pending, payment recorded, slip available, bulk payment recorded"],
            ["Advance", "Requested, approved, rejected, paid"],
            ["Full and final", "Requested, approved, payment recorded"],
        ],
    )
    add_p(doc, "A tap opens an allowed phone screen only after sign-in and only if that person may open that record. Web addresses that start with /admin are not opened on the phone. Titles and lock-screen text do not include salary amounts, bank accounts, or private employee details." if en else "टॅप केल्यावर परवानगी असलेले फोन पान साइन इननंतर आणि त्या नोंदीचा अधिकार असल्यास उघडते. /admin ने सुरू होणारा वेब पत्ता फोनवर उघडत नाही. शीर्षक आणि लॉक स्क्रीनवर पगार, बँक खाते किंवा खाजगी कर्मचारी तपशील येत नाही.")
    add_h(doc, "Delivery limit" if en else "पोहोचण्याची मर्यादा")
    add_p(doc, "Firebase Cloud Messaging is implemented and the automated tests passed with mocked network calls. Actual delivery to an Android phone was not verified. No authorized phone or emulator was connected, and no test message was sent to a production employee device. Do not tell staff that push delivery has been proven on a handset. Force-stop, battery limits, a denied permission, or a silenced channel can still block a banner even when the inbox row exists." if en else "Firebase Cloud Messaging तयार केले आहे आणि आपोआप चाचण्या नकली नेटवर्कने पास झाल्या. अँड्रॉइड फोनवर प्रत्यक्ष पोहोच तपासलेली नाही. अधिकृत फोन किंवा एम्युलेटर जोडलेला नव्हता आणि उत्पादन कर्मचाऱ्याच्या डिव्हाइसवर चाचणी संदेश पाठवला नाही. पुश फोनवर सिद्ध झाला आहे असे कर्मचाऱ्यांना सांगू नका. फोर्स-स्टॉप, बॅटरी मर्यादा, नकारलेली परवानगी किंवा बंद चॅनलमुळे बॅनर येणार नाही, जरी पेटीत ओळ असली तरी.")
    save(doc, ROOT / "06_Notification_Training" / f"SkillNexus ERP Notification Management - {'English' if en else 'Marathi'}.docx")


ROLES = [
    ("Admin", "web", "Whole organization. Creates centers, users, payroll settings, and can reset a phone binding.", "Cannot be used as an employee punch login. Do not do daily field work in this account."),
    ("Director", "web and phone", "Assigned centers only. Final approval for payroll, attendance correction, and reversals. Assigns tasks to center managers.", "Cannot pay salaries. Cannot see centers that are not assigned."),
    ("Finance Team", "web only", "Records expense and salary payments, reads payroll reports, and uses the web notification inbox.", "No phone sign-in. Cannot approve the salary sheet. Cannot change salary configuration."),
    ("Center Coordinator", "web and phone", "Verifies the salary sheet. Starts a center manager's own attendance correction. Reviews assigned centers.", "Does not generate the sheet and does not record payment. Cannot approve a correction they requested."),
    ("Center Manager", "web and phone", "Daily center owner. Attendance, routes, leave, admissions, tasks, expenses, wallet, and payroll generation.", "Cannot change an employee salary. Cannot approve their own correction or their own payroll submission."),
    ("Employee", "phone", "Own attendance, leave, admissions where the designation allows, tasks, expenses, field activity, and own salary.", "Cannot open another employee's salary or another center."),
]

STAFF = [
    ("Mobilizer", True, "Field visits, route tracking, and presence alerts. Expense submissions are labeled Mobilizer."),
    ("Trainer", True, "Training-batch admissions and own attendance. No separate trainer payroll screen."),
    ("MIS", True, "Admission entry and own attendance. Reports for the center are still opened by the manager or coordinator."),
    ("Housekeeper", True, "May submit admissions. There is no separate housekeeping inventory screen."),
    ("Counsellor", False, "The software label is Counsellor. The server refuses a new admission from this designation."),
    ("Placement Officer", False, "Uses the employee phone modules except new admissions."),
    ("Receptionist", False, "Front-desk attendance and own requests. Cannot submit admissions."),
    ("Q Team", False, "The software label is Q Team. This is the quality designation. There is no separate quality audit module."),
    ("Warden", False, "Employee phone modules. Hostel occupancy screens are not registered."),
    ("Watchman", False, "Own attendance and own requests. Gate-pass software is not a module."),
    ("Food & Hostel Supervisor", False, "Food and hostel permission names are reserved only. Those screens are not available. Admissions are refused."),
]


def build_role(lang, name, where, can, cannot, staff_note=None):
    doc = new_doc()
    en = lang == "en"
    cover(doc, f"{name} manual" if en else f"{name} पुस्तिका", where if en else where, lang)
    add_h(doc, "Sign in and home" if en else "साइन इन आणि मुख्य पान")
    add_p(doc, f"Use the Login ID issued for the {name} account. The password is issued by an administrator and is not printed in this kit." if en else f"{name} खात्यासाठी दिलेला Login ID वापरा. पासवर्ड प्रशासक देतो आणि या संचात छापलेला नाही.")
    if name == "Finance Team":
        add_figure(doc, "web-finance-dashboard.png", "Figure. Finance home." if en else "आकृती. Finance मुख्य पान.", ["1. Web menu only." if en else "1. फक्त वेब मेनू.", "2. No phone application." if en else "2. फोन अनुप्रयोग नाही."])
    elif name == "Director":
        add_figure(doc, "web-director-dashboard.png", "Figure. Director home." if en else "आकृती. Director मुख्य पान.", ["1. Assigned centers only." if en else "1. फक्त नियुक्त केंद्रे.", "2. Task group is in the left menu." if en else "2. कामांचा गट डाव्या मेनूमध्ये आहे."])
    elif name == "Center Coordinator":
        add_figure(doc, "web-coordinator-dashboard.png", "Figure. Coordinator home." if en else "आकृती. Coordinator मुख्य पान.", ["1. Target performance uses confirmed admissions." if en else "1. लक्ष्य कामगिरी पुष्टी झालेल्या प्रवेशांवर आहे."])
    elif name == "Center Manager":
        add_figure(doc, "web-manager-dashboard.png", "Figure. Center Manager home." if en else "आकृती. Center Manager मुख्य पान.", ["1. Wallet, mobilizer tracking, admissions, and attendance are on one home page." if en else "1. वॉलेट, मोबिलायझर ट्रॅकिंग, प्रवेश आणि हजेरी एका पानावर आहेत."])
    elif name == "Admin":
        add_figure(doc, "web-admin-dashboard.png", "Figure. Admin home." if en else "आकृती. Admin मुख्य पान.", ["1. Organization-wide cards." if en else "1. संपूर्ण संस्थेची कार्डे."])
        add_figure(doc, "web-admin-team.png", "Figure. Team Management. Path: People, Team Management." if en else "आकृती. Team Management. मार्ग: People, Team Management.", ["1. New User creates a login." if en else "1. New User लॉगिन तयार करते.", "2. Edit changes the person. Delete removes the login according to the deletion rules." if en else "2. Edit व्यक्ती बदलते. Delete हटवण्याच्या नियमांनुसार लॉगिन काढते."])
        add_figure(doc, "web-admin-devices.png", "Figure. Device Management. Path: System, Device Management." if en else "आकृती. Device Management. मार्ग: System, Device Management.", ["1. Director, Center Manager, and Employee phone logins bind to one device." if en else "1. Director, Center Manager आणि Employee फोन लॉगिन एका डिव्हाइसला बांधले जाते.", "2. Reset Device is for a phone change. Admin web login is not device-locked." if en else "2. Reset Device फोन बदलण्यासाठी आहे. Admin वेब लॉगिन डिव्हाइसने कुलूपबंद नाही."])
    else:
        add_p(doc, "This designation signs in as an Employee on the phone. There is no separate website dashboard for this designation." if en else "हे पदनाम फोनवर Employee म्हणून साइन इन होते. या पदनामाचे वेगळे वेब डॅशबोर्ड नाही.")
    add_h(doc, "Authorized work" if en else "अधिकृत काम")
    add_p(doc, can if en else "पानावरील बटणांची इंग्रजी नावे तशीच ठेवली आहेत. या भूमिकेचे काम खाली इंग्रजीत दिले आहे, कारण तीच नावे सॉफ्टवेअरमध्ये दिसतात. " + can)
    if staff_note:
        add_p(doc, staff_note if en else staff_note)
    add_h(doc, "Phone home for an employee designation" if en else "कर्मचारी पदनामाचे फोन मुख्य पान")
    if name == "Employee" or staff_note:
        add_bullets(doc, [
            "Attendance, Leave, My Tasks, My Salary, Expenses, and Field Activity.",
            "Admission and My Targets are on the home page. The server accepts a new admission only for Trainer, Mobilizer, Housekeeper, and MIS.",
            "My Salary shows own slips, advance, and ledger. It does not show coworkers.",
        ] if en else [
            "Attendance, Leave, My Tasks, My Salary, Expenses आणि Field Activity.",
            "Admission आणि My Targets मुख्य पानावर आहेत. नवीन प्रवेश फक्त Trainer, Mobilizer, Housekeeper आणि MIS साठी सर्व्हर स्वीकारतो.",
            "My Salary स्वतःच्या स्लिप, अ‍ॅडव्हान्स आणि लेजर दाखवते. सहकाऱ्यांचा पगार दिसत नाही.",
        ])
    add_h(doc, "Management groups on the phone" if en else "फोनवरील व्यवस्थापन गट")
    if name in {"Director", "Center Coordinator", "Center Manager"}:
        add_p(doc, "Team Management contains Users / Employees where that role may open people, Attendance, Employee Routes, and Leave Requests. Admissions Management contains Admissions. Admission Targets are included for the Center Manager and for a director who is looking at one center. Task Management contains My Tasks, Assign Task, and Assigned Tasks. The Center Manager also has Center Wallet and Payroll Management. A coordinator does not get every manager action: payroll generation stays with the Center Manager." if en else "Team Management मध्ये Users / Employees, Attendance, Employee Routes आणि Leave Requests येतात, जिथे त्या भूमिकेला लोक उघडता येतात. Admissions Management मध्ये Admissions येतात. Admission Targets Center Manager ला आणि एक केंद्र पाहणाऱ्या director ला मिळतात. Task Management मध्ये My Tasks, Assign Task आणि Assigned Tasks येतात. Center Manager ला Center Wallet आणि Payroll Managementही असते. समन्वयकाला व्यवस्थापकाची प्रत्येक क्रिया मिळत नाही. पगार पत्रक Center Manager तयार करतो.")
    else:
        add_p(doc, "This role does not use the manager phone groups." if en else "ही भूमिका व्यवस्थापकाचे फोन गट वापरत नाही.")
    add_h(doc, "Responsibilities" if en else "जबाबदाऱ्या")
    add_table(doc, ["Cycle", "Do this"], [
        ["Daily", "Open the inbox and clear items waiting for this role." if en else "पेटी उघडा आणि या भूमिकेची प्रतीक्षा संपवा."],
        ["Weekly", "Confirm that routes, leave, and expenses are not stuck." if en else "मार्ग, रजा आणि खर्च अडकले नाहीत हे तपासा."],
        ["Monthly", "Complete the payroll step that belongs to this role only." if en else "फक्त या भूमिकेची पगार पायरी पूर्ण करा."],
    ])
    add_h(doc, "Software block" if en else "सॉफ्टवेअर अडवणूक")
    add_p(doc, cannot if en else cannot)
    add_h(doc, "Common mistakes" if en else "नेहमीच्या चुका")
    add_bullets(doc, [
        "Using another person's Login ID.",
        "Treating a wallet balance as the salary balance.",
        "Expecting a phone banner when notification permission was denied. Open the inbox instead.",
        "Approving your own request. The software rejects it.",
    ] if en else [
        "दुसऱ्याचा Login ID वापरणे.",
        "वॉलेट शिल्लक पगार शिल्लक समजणे.",
        "सूचना परवानगी नाकारली असता बॅनरची अपेक्षा करणे. त्याऐवजी पेटी उघडा.",
        "स्वतःची विनंती मंजूर करणे. सॉफ्टवेअर नाकारते.",
    ])
    add_h(doc, "Exercise" if en else "सराव")
    add_p(doc, f"Sign in as {name} on the correct surface. Name three menu items you can see and one action the software will not allow. Open one record and confirm it belongs to your center." if en else f"योग्य ठिकाणी {name} म्हणून साइन इन करा. दिसणारे तीन मेनू आणि सॉफ्टवेअर नाकारेल अशी एक क्रिया सांगा. एक नोंद उघडून ती तुमच्या केंद्राची आहे का ते तपासा.")
    add_h(doc, "Questions" if en else "प्रश्न")
    add_p(doc, "Where do I work, web or phone? What do I approve? What must I never change? Who do I call if the device is replaced?" if en else "मी वेबवर की फोनवर काम करतो? मी काय मंजूर करतो? मी काय कधी बदलू नये? फोन बदलला तर कोणाला सांगू?")
    folder = ROOT / "02_Role_Wise_Manuals"
    save(doc, folder / f"SkillNexus ERP {name} Manual - {'English' if en else 'Marathi'}.docx")


MODULES = [
    ("Attendance Management", "Employees punch in and out. Managers review team attendance and routes. Weekly off and holidays are payroll inputs, not a second attendance product.", "web-manager-dashboard.png", "Figure. Center Manager home. Today the demonstration employee is Not Marked."),
    ("Attendance Correction", "Use the payroll correction form for a completed day. Manager, then coordinator, then director. A manager's own correction starts with the coordinator and goes to the director.", "web-admin-payroll-november.png", "Figure. Payroll Management. Attendance Correction is one of the sections."),
    ("Admissions", "Trainer, Mobilizer, Housekeeper, and MIS may submit. The center manager reviews. Confirm, reject, or revert. Targets count confirmed admissions.", "web-manager-dashboard.png", "Figure. Center Manager home shows one pending admission."),
    ("Task Management", "My Tasks, Assign Task, and Assigned Tasks exist for the director, coordinator, and center manager. Employees see My Tasks. Completion notifies the assigner.", "web-director-dashboard.png", "Figure. Director menu contains the three task items."),
    ("Expense Management", "An employee submits a claim. The center path approves or rejects it. Payment is recorded from the Center Wallet, not from payroll.", "web-admin-expenses.png", "Figure. Admin expense list was empty in this demonstration. The manager home showed 1 pending approval."),
    ("Center Wallet", "Petty cash. Add funds, transfers, returns, ledger, and wallet reports. Low balance and reversals stay in the wallet. Salary does not.", "web-admin-wallet.png", "Figure. Center Wallet overview. Demonstration balances are zero."),
    ("Finance Team", "Web only. Pay approved expenses and approved salaries. Use Payment Reports and the web notification inbox.", "web-finance-dashboard.png", "Figure. Finance Team web home. No phone login."),
    ("Salary Configuration", "Admin or Director only. Simple or professional structure, effective date, revision reason, and bank confirmation.", "web-admin-payroll-november.png", "Figure. Employee Salary is a Payroll Management section. A Center Manager cannot save it."),
    ("Monthly Payroll Processing", "Manager generates and submits. Coordinator verifies. Director locks by final approval.", "web-admin-payroll-november.png", "Figure. Demo Center, November 2026, demonstration net 15390.00."),
    ("Salary Payment", "Finance records individual or bulk payment after approval. A recorded payment is not a bank transfer.", "web-admin-salary-payments.png", "Figure. Salary Payments. The demonstration line is paid."),
    ("Salary Advance", "Request, approve, Finance payment, ledger. No amount on the phone banner.", "web-admin-payroll-november.png", "Figure. Salary Advance and Advance Ledger are on this page."),
    ("Advance Recovery", "Full or installment recovery from a start month, capped by the payable salary. Repayment after reversal is a separate authorized entry.", "web-admin-payroll-report.png", "Figure. Payroll Reports includes Advance Recovery."),
    ("Full and Final Settlement", "Exit pay, deductions, approval, Finance payment, PDF, then the employee becomes inactive.", "web-admin-payroll-report.png", "Figure. Payroll Reports includes Full and Final Settlement."),
    ("Notification Management", "Inbox always. Android permission is optional for banners. Push to a handset was not verified in this release.", "web-finance-notifications.png", "Figure. Finance inbox. No salary amount is shown."),
]


def build_module(lang, title, body, image=None, caption=""):
    doc = new_doc()
    en = lang == "en"
    cover(doc, title if en else title, "Module manual" if en else "विभाग पुस्तिका", lang)
    add_h(doc, "Purpose" if en else "हेतू")
    add_p(doc, body if en else body)
    if image:
        add_figure(doc, image, caption if en else caption, [
            "1. This is a signed-in local demonstration screen, not a phone screen." if en else "1. हे स्थानिक साइन-इन केलेले वेब पान आहे, फोन पान नाही.",
            "2. Use the menu name visible in the picture. Do not open another center." if en else "2. चित्रातील मेनू नाव वापरा. दुसरे केंद्र उघडू नका.",
        ])
    add_p(doc, "This manual covers only this module. Payroll calculation examples are in the Payroll Training Manual. Do not copy salary amounts into a notification." if en else "ही पुस्तिका फक्त या विभागासाठी आहे. पगार उदाहरणे Payroll Training Manual मध्ये आहेत. सूचनेत पगाराची रक्कम टाकू नका.")
    add_h(doc, "Steps" if en else "पायऱ्या")
    add_bullets(doc, [
        "Sign in with the role that owns this step.",
        "Open the module from the menu named on screen. Do not use another center's record.",
        "Complete the required reason or evidence when the screen asks.",
        "Submit once. A second submission can create a duplicate if the first one is still active.",
        "Check the inbox for the next person. A missing banner does not mean the record failed.",
    ] if en else [
        "ही पायरी जिच्याकडे आहे त्या भूमिकेने साइन इन करा.",
        "पानावर दिसणाऱ्या मेनूमधून विभाग उघडा. दुसऱ्या केंद्राची नोंद वापरू नका.",
        "पान कारण किंवा पुरावा मागत असेल तर तो द्या.",
        "एकदा पाठवा. पहिली विनंती सक्रिय असताना दुसरी नक्कल करू शकते.",
        "पुढच्या व्यक्तीची पेटी पाहा. बॅनर न आला म्हणजे नोंद अयशस्वी झाली असे नाही.",
    ])
    add_h(doc, "Result" if en else "निकाल")
    add_p(doc, "The record shows the next status. If the software shows an error, read it and correct that field. Do not keep pressing the same button." if en else "नोंद पुढील स्थिती दाखवते. त्रुटी आली तर ती वाचा आणि ते क्षेत्र दुरुस्त करा. तोच बटण पुन्हा पुन्हा दाबू नका.")
    save(doc, ROOT / "03_Module_Manuals" / f"SkillNexus ERP {title} - {'English' if en else 'Marathi'}.docx")


def build_trainer_and_sop(lang):
    doc = new_doc()
    en = lang == "en"
    cover(doc, "Trainer Guide" if en else "प्रशिक्षक मार्गदर्शक", "Two-day programme" if en else "दोन दिवसांचा कार्यक्रम", lang)
    add_h(doc, "Preparation" if en else "तयारी")
    add_bullets(doc, [
        "Use demonstration logins. Do not train on production employee records.",
        "Confirm the sign-in page shows SkillNexus ERP and the corporate logo.",
        "Prepare one center, one paid salary example, one empty wallet, and one finance inbox item.",
        "Tell the room that phone pictures are not in this kit because no handset was captured.",
        "Tell the room that Android push was not verified on a device.",
    ] if en else [
        "नमुना लॉगिन वापरा. उत्पादन कर्मचाऱ्यांच्या नोंदींवर प्रशिक्षण देऊ नका.",
        "साइन-इन पानावर SkillNexus ERP आणि अधिकृत लोगो आहे का ते पाहा.",
        "एक केंद्र, एक भरलेले पगार उदाहरण, एक रिकामे वॉलेट आणि एक Finance पेटी आयटम तयार ठेवा.",
        "फोनची चित्रे या संचात नाहीत, कारण फोन जोडलेला नव्हता, हे वर्गात सांगा.",
        "अँड्रॉइड पुश डिव्हाइसवर तपासलेला नाही हे सांगा.",
    ])
    add_h(doc, "Day 1" if en else "पहिला दिवस")
    add_table(doc, ["Time", "Audience", "Show"], [
        ["09:30", "Everyone", "Sign-in, branding, role boundaries"],
        ["11:00", "Employees", "Attendance, leave, tasks, expenses, own salary"],
        ["14:00", "Managers", "Dashboard groups, admissions, routes, wallet"],
        ["16:00", "Practice", "Each person names one blocked action"],
    ])
    add_h(doc, "Day 2" if en else "दुसरा दिवस")
    add_table(doc, ["Time", "Audience", "Show"], [
        ["09:30", "Payroll group", "Settings, examples, correction, generate, approve"],
        ["11:30", "Finance", "Payment, reports, reversal, web inbox"],
        ["14:00", "Everyone", "Notifications and what a banner cannot promise"],
        ["15:30", "Assessment", "Role paper and one live task"],
    ])
    add_h(doc, "Questions to ask" if en else "विचाराचे प्रश्न")
    add_bullets(doc, [
        "Does a full 28-day month pay less than a 31-day month when attendance is complete?",
        "Can the Center Manager edit the saved salary?",
        "Does Finance get a phone login?",
        "Does recording NEFT in SkillNexus move the money?",
        "What remains available if notification permission is denied?",
    ] if en else [
        "हजेरी पूर्ण असताना 28 दिवसांचा महिना 31 दिवसांपेक्षा कमी पगार देतो का?",
        "Center Manager जतन केलेला पगार बदलू शकतो का?",
        "Finance ला फोन लॉगिन मिळते का?",
        "SkillNexus मध्ये NEFT नोंदवल्याने पैसे हलतात का?",
        "सूचना परवानगी नाकारली तर काय चालू राहते?",
    ])
    add_p(doc, "Answers: no, the full month pays the configured salary; no; no; no; the whole application and the inbox remain." if en else "उत्तरे: नाही, पूर्ण महिना ठरलेला पगार देतो; नाही; नाही; नाही; संपूर्ण अनुप्रयोग आणि पेटी राहते.")
    save(doc, ROOT / "10_Trainer_Guide" / f"SkillNexus ERP Trainer Guide - {'English' if en else 'Marathi'}.docx")

    sop = new_doc()
    cover(sop, "Standard operating procedures" if en else "मानक कार्यपद्धती", "Daily, weekly, monthly" if en else "दैनंदिन, साप्ताहिक, मासिक", lang)
    add_h(sop, "Monthly payroll SOP" if en else "मासिक पगार SOP")
    steps = [
        "Director or Admin confirms the center settings, weekly off, holidays, and legal employer.",
        "Director or Admin confirms every active employee has a salary effective on or before the month.",
        "Center Manager closes attendance corrections for completed days.",
        "Center Manager generates the draft and reads payable days against attendance.",
        "Center Manager submits. Coordinator verifies. Director approves.",
        "Finance pays from the approved sheet and files the bank advice outside SkillNexus.",
        "Finance reconciles the salary payment report to the bank statement. Wallet ledger is reconciled separately.",
    ] if en else [
        "Director किंवा Admin केंद्र सेटिंग, साप्ताहिक सुट्टी, सुट्ट्या आणि कायदेशीर नियोक्ता तपासतो.",
        "Director किंवा Admin प्रत्येक सक्रिय कर्मचाऱ्याचा पगार त्या महिन्यावर किंवा आधी प्रभावी आहे का ते तपासतो.",
        "Center Manager पूर्ण झालेल्या दिवसांच्या हजेरी दुरुस्त्या बंद करतो.",
        "Center Manager मसुदा तयार करतो आणि देय दिवस हजेरीशी जुळवतो.",
        "Center Manager पाठवतो. Coordinator तपासतो. Director मंजूर करतो.",
        "Finance मंजूर पत्रकावरून पैसे नोंदवते आणि बँक सल्ला SkillNexus बाहेर जतन करते.",
        "Finance पगार पेमेंट अहवाल बँक स्टेटमेंटशी जुळवते. वॉलेट लेजर वेगळे जुळवले जाते.",
    ]
    for i, step in enumerate(steps, 1):
        add_p(sop, f"{i}. {step}")
    add_h(sop, "Finance reconciliation SOP" if en else "Finance जुळवणी SOP")
    add_bullets(sop, [
        "Open Salary Payments and Pending Salary Payments for the month.",
        "Match each recorded reference to the bank advice. Do not type a real account number into training notes.",
        "Open Payment Reports for expense payments and match them to the Center Wallet ledger.",
        "A salary total must not be explained by a wallet balance.",
        "Unmatched items stay open. Do not mark a salary paid to make the report look complete.",
    ] if en else [
        "त्या महिन्याचे Salary Payments आणि Pending Salary Payments उघडा.",
        "प्रत्येक नोंदलेला संदर्भ बँक सल्ल्याशी जुळवा. प्रशिक्षण नोंदीत खरे खाते क्रमांक लिहू नका.",
        "खर्च पेमेंटसाठी Payment Reports उघडा आणि Center Wallet लेजरशी जुळवा.",
        "पगाराची बेरीज वॉलेट शिल्लकीने समजावू नका.",
        "न जुळलेले आयटम उघडे ठेवा. अहवाल पूर्ण दिसावा म्हणून पगार भरला म्हणून चिन्हांकित करू नका.",
    ])
    save(sop, ROOT / "11_SOP" / f"SkillNexus ERP SOP - {'English' if en else 'Marathi'}.docx")


def build_assessment(lang):
    doc = new_doc()
    en = lang == "en"
    cover(doc, "Exercises and assessment" if en else "सराव आणि मूल्यमापन", "Answer key included" if en else "उत्तरे समाविष्ट", lang)
    add_h(doc, "Multiple choice" if en else "बहुपर्यायी")
    questions = [
        ("Who records a salary payment?", "Finance Team", "Center Manager / Director / Employee"),
        ("Who can change a configured salary?", "Admin or Director", "Center Manager / Finance / Employee"),
        ("What does a full-attendance month pay?", "The configured monthly salary", "Salary times 30 divided by calendar days, even when payable days equal calendar days"),
        ("Where does Finance read notifications?", "The web inbox", "The phone application"),
        ("What happens if Android notification permission is denied?", "The inbox and all modules remain", "The person is logged out"),
    ] if en else [
        ("पगार पेमेंट कोण नोंदवते?", "Finance Team", "Center Manager / Director / Employee"),
        ("ठरलेला पगार कोण बदलू शकते?", "Admin किंवा Director", "Center Manager / Finance / Employee"),
        ("पूर्ण हजेरीचा महिना किती देतो?", "ठरलेला मासिक पगार", "देय दिवस कॅलेंडर दिवसांएवढे असले तरी पगार गुणिले 30 भागिले कॅलेंडर दिवस"),
        ("Finance सूचना कुठे वाचते?", "वेब पेटी", "फोन अनुप्रयोग"),
        ("अँड्रॉइड सूचना परवानगी नाकारली तर काय होते?", "पेटी आणि सर्व विभाग राहतात", "व्यक्ती लॉग आउट होते"),
    ]
    for i, (q, ok, bad) in enumerate(questions, 1):
        add_p(doc, f"{i}. {q}")
        add_p(doc, f"Answer: {ok}. Not: {bad}.", 10)
    add_h(doc, "True or false" if en else "खरे की खोटे")
    facts = [
        ("Paid payroll can be reopened directly.", False),
        ("A weekly off is paid when it is configured.", True),
        ("SkillNexus can be saved as the legal employer.", False),
        ("Push delivery to a handset was verified for this kit.", False),
        ("An employee can see only their own salary records.", True),
    ]
    for text, answer in facts:
        label = "True" if answer else "False"
        if not en:
            label = "खरे" if answer else "खोटे"
        add_p(doc, f"{text}  —  {label}")
    add_h(doc, "Scenario" if en else "परिस्थिती")
    add_p(doc, "A center manager generated November, the coordinator verified it, and the director approved it. Finance has not paid. The manager finds one wrong absence. What is allowed? The director may reopen because nothing is paid, with a reason. The sheet must be generated or corrected, submitted, verified, and approved again. If Finance had already paid that line, reopen is blocked and a reversal is required." if en else "व्यवस्थापकाने नोव्हेंबर तयार केला, समन्वयकाने तपासला आणि संचालकांनी मंजूर केला. Finance ने पैसे दिलेले नाहीत. एक गैरहजेरी चुकीची आहे. काय चालते? काहीही भरले नसल्यामुळे संचालक कारणासह पुन्हा उघडू शकतो. पत्रक पुन्हा तयार किंवा दुरुस्त करून पाठवावे, तपासावे आणि मंजूर करावे. त्या ओळीचे पैसे दिल्यास पुन्हा उघडणे बंद होते आणि रिव्हर्सल हवा.")
    add_h(doc, "Checklist" if en else "यादी")
    add_bullets(doc, [
        "Signed in on the correct surface.",
        "Named the next approver.",
        "Did not expose a salary amount in a sample notification.",
        "Separated wallet and payroll in the explanation.",
        "Stated the push-delivery limit correctly.",
    ] if en else [
        "योग्य ठिकाणी साइन इन केले.",
        "पुढचा मंजूर करणारा सांगितला.",
        "नमुना सूचनेत पगार रक्कम दाखवली नाही.",
        "वॉलेट आणि पगार स्पष्ट वेगळे केले.",
        "पुश पोहोच मर्यादा बरोबर सांगितली.",
    ])
    save(doc, ROOT / "12_Exercises_and_Assessments" / f"SkillNexus ERP Assessment - {'English' if en else 'Marathi'}.docx")


def build_quick(lang):
    doc = new_doc()
    en = lang == "en"
    cover(doc, "Quick reference" if en else "जलद संदर्भ", "One card for the room" if en else "वर्गासाठी एक कार्ड", lang)
    add_table(doc, ["I need to", "I open", "I must be"], [
        ["Punch attendance", "Phone, Attendance", "Employee or Center Manager"],
        ["Approve leave", "Leave Requests", "Center Manager for the center"],
        ["Generate salary", "Payroll, Generate", "Center Manager"],
        ["Verify salary", "Payroll approvals", "Center Coordinator"],
        ["Approve salary", "Payroll approvals", "Director"],
        ["Pay salary", "Salary Payments", "Finance Team"],
        ["Reset a phone", "Device Management", "Admin"],
        ["Read a banner failure", "In-app inbox", "The signed-in person"],
    ])
    save(doc, ROOT / "13_Quick_Reference" / f"SkillNexus ERP Quick Reference - {'English' if en else 'Marathi'}.docx")


def build_index(lang):
    doc = new_doc()
    en = lang == "en"
    cover(doc, "Training index" if en else "प्रशिक्षण सूची", "Who reads which file" if en else "कोणती फाइल कोण वाचते", lang)
    add_table(doc, ["Role", "Read these"], [
        ["Admin", "Complete manual, Admin manual, Device page, Payroll manual"],
        ["Director", "Director manual, Payroll manual, correction and reopen sections"],
        ["Finance Team", "Finance manual, Salary Payment, Notification manual, SOP"],
        ["Center Coordinator", "Coordinator manual, payroll verify step, correction special case"],
        ["Center Manager", "Manager manual, monthly payroll SOP, wallet manual"],
        ["Every employee designation", "Employee manual plus the one designation manual"],
        ["Trainer of the class", "Trainer Guide, assessment, this index"],
    ])
    add_p(doc, "Training Kit V1 remains in docs/training and was not overwritten." if en else "Training Kit V1 docs/training मध्ये आहे आणि तो बदललेला नाही.")
    save(doc, ROOT / "00_Index" / f"SkillNexus ERP Training Index - {'English' if en else 'Marathi'}.docx")
    text = ROOT / "00_Index" / f"SkillNexus ERP Training Index - {'English' if en else 'Marathi'}.md"
    text.write_text(
        "# SkillNexus ERP Training Kit V2\n\nEverything in One Ecosystem.\n\nSource commit 6b534d1. Application version 1.0.12+21.\n\nV1 is preserved at docs/training.\n",
        encoding="utf-8",
    )


def build_diagrams():
    folder = ROOT / "09_Workflow_Diagrams"
    folder.mkdir(parents=True, exist_ok=True)
    flows = {
        "payroll_approval": ["Center Manager generates", "Center Manager submits", "Coordinator verifies", "Director approves", "Finance records payment"],
        "attendance_correction": ["Completed day", "Manager submits employee correction", "Coordinator approves", "Director approves", "Attendance updates"],
        "manager_own_correction": ["Coordinator starts manager correction", "Director approves or rejects", "Requester cannot approve it"],
        "expense": ["Employee submits", "Center approval", "Rejection stops", "Finance pays from wallet"],
        "advance": ["Employee requests", "Approval", "Finance pays", "Payroll recovers installment"],
        "reopen": ["Approved and unpaid", "Director enters reason", "Snapshot kept", "Draft again", "Approve again"],
        "notification": ["Business action commits", "Inbox row saved", "Push attempted if allowed", "Tap opens an authorized screen"],
        "full_and_final": ["Last working day", "Settlement drafted", "Approval", "Finance pays", "Employee inactive"],
    }
    font = ImageFont.load_default()
    for name, steps in flows.items():
        img = Image.new("RGB", (1400, 220 + len(steps) * 70), "white")
        draw = ImageDraw.Draw(img)
        draw.rectangle((0, 0, 1400, 70), fill=(11, 45, 107))
        draw.text((24, 24), "SkillNexus ERP  ·  " + name.replace("_", " "), fill="white", font=font)
        for i, step in enumerate(steps):
            y = 100 + i * 70
            draw.rounded_rectangle((40, y, 1360, y + 50), 8, fill=(232, 241, 255), outline=(13, 110, 253))
            draw.ellipse((52, y + 12, 76, y + 36), fill=(11, 45, 107))
            draw.text((58, y + 16), str(i + 1), fill="white", font=font)
            draw.text((90, y + 16), step, fill=(11, 45, 107), font=font)
        img.save(folder / f"{name}.png")
    doc = new_doc()
    cover(doc, "Workflow diagrams", "Implemented paths only", "en")
    add_p(doc, "Each picture is a training diagram of the current software path. It is not a screenshot.")
    for name in flows:
        add_h(doc, name.replace("_", " "), 2)
        p = doc.add_paragraph()
        p.add_run().add_picture(str(folder / f"{name}.png"), width=Cm(16.5))
    save(doc, folder / "SkillNexus ERP Workflow Diagrams - English.docx")


def build_samples():
    folder = ROOT / "14_Sample_Reports"
    folder.mkdir(parents=True, exist_ok=True)
    wb = Workbook()
    ws = wb.active
    ws.title = "Calculator examples"
    header = ["Example", "Calendar", "Payable", "Earned", "Attendance deduction", "Statutory", "Advance", "Net"]
    ws.append(["DEMONSTRATION SAMPLE. Produced from PayrollCalculator. Not downloaded from the payroll screen."])
    ws.append(header)
    for row in payroll_examples_table():
        ws.append(row)
    demo = wb.create_sheet("November demo center")
    demo.append(["DEMONSTRATION SAMPLE from the signed-in Monthly Salary Register. Synthetic employee."])
    demo.append(["Center", "Employee", "Code", "Month", "Gross", "Earned", "Deductions", "Net", "Status", "Employer"])
    demo.append(["Demo Center", "Demo Mobilizer", "E001", "11/2026", "18000.00", "17100.00", "2610.00", "15390.00", "paid", "Param Social Foundation"])
    slip = wb.create_sheet("Salary slip sample")
    slip.append(["DEMONSTRATION SAMPLE. Not a PDF exported from the slip button."])
    slip.append(["Employer", "Param Social Foundation"])
    slip.append(["Software", "SkillNexus ERP"])
    slip.append(["Employee", "Demo Mobilizer"])
    slip.append(["Month", "November 2026"])
    slip.append(["Structure", "Simple"])
    slip.append(["Monthly gross", "18000.00"])
    slip.append(["Payable days", "28.50"])
    slip.append(["Earned", "17100.00"])
    slip.append(["Attendance deduction", "900.00"])
    slip.append(["Other deductions in the register total", "1710.00 configured statutory portion"])
    slip.append(["Net", "15390.00"])
    slip.append(["Note", "Statutory amounts are configured amounts, not a legal rate calculation."])
    navy = PatternFill("solid", fgColor="0B2D6B")
    thin = Border(left=Side(style="thin", color="D0D7E2"), right=Side(style="thin", color="D0D7E2"), top=Side(style="thin", color="D0D7E2"), bottom=Side(style="thin", color="D0D7E2"))
    for sheet in wb.worksheets:
        for cell in sheet[2]:
            cell.font = Font(name="Calibri", bold=True, color="FFFFFF")
            cell.fill = navy
        for row in sheet.iter_rows():
            for cell in row:
                if cell.row == 2:
                    continue
                cell.font = Font(name="Calibri", size=11, color="1F2937")
                cell.alignment = Alignment(wrap_text=True, vertical="center")
                cell.border = thin
        sheet.freeze_panes = "A3"
        sheet.row_dimensions[1].height = 30
        for col in sheet.columns:
            sheet.column_dimensions[col[0].column_letter].width = 28
    wb.save(folder / "SkillNexus ERP Payroll Demonstration Samples.xlsx")


def add_slide(prs, title, bullets, notes):
    layout = prs.slide_layouts[1]
    slide = prs.slides.add_slide(layout)
    slide.shapes.title.text = title
    body = slide.placeholders[1].text_frame
    body.clear()
    for i, bullet in enumerate(bullets):
        p = body.paragraphs[0] if i == 0 else body.add_paragraph()
        p.text = bullet
        p.level = 0
        p.font.size = PptPt(20)
        p.font.name = "Poppins"
        p.font.color.rgb = PptColor(0x1F, 0x29, 0x37)
    slide.notes_slide.notes_text_frame.text = notes
    fill = slide.background.fill
    fill.solid()
    fill.fore_color.rgb = PptColor(0xFF, 0xFF, 0xFF)
    title_run = slide.shapes.title.text_frame.paragraphs[0]
    title_run.font.color.rgb = PptColor(0x0B, 0x2D, 0x6B)
    title_run.font.name = "Poppins"
    title_run.font.size = PptPt(30)


def deck(path, slides):
    prs = Presentation()
    prs.slide_width = Emu(12192000)
    prs.slide_height = Emu(6858000)
    cover_layout = prs.slide_layouts[0]
    first = prs.slides.add_slide(cover_layout)
    first.shapes.title.text = slides[0][0]
    first.placeholders[1].text = "SkillNexus ERP\nEverything in One Ecosystem.\nCodevizor Technologies Pvt. Ltd."
    for title, bullets, notes in slides[1:]:
        add_slide(prs, title, bullets, notes)
    path.parent.mkdir(parents=True, exist_ok=True)
    prs.save(path)
    return len(prs.slides)


MR_TITLES = {
    "Complete SkillNexus ERP training": "संपूर्ण SkillNexus ERP प्रशिक्षण",
    "Product": "उत्पादन",
    "Who signs in where": "कोण कुठे साइन इन करते",
    "Sign in": "साइन इन",
    "Admin home": "Admin मुख्य पान",
    "Director home": "Director मुख्य पान",
    "Coordinator home": "Coordinator मुख्य पान",
    "Center Manager home": "Center Manager मुख्य पान",
    "Finance home": "Finance मुख्य पान",
    "Employee phone": "कर्मचाऱ्याचा फोन",
    "Designations": "पदनामे",
    "Attendance": "हजेरी",
    "Routes": "मार्ग",
    "Leave": "रजा",
    "Admissions": "प्रवेश",
    "Tasks": "कामे",
    "Expenses": "खर्च",
    "Center Wallet": "Center Wallet",
    "Payroll settings": "पगार सेटिंग",
    "Salary configuration": "पगार रचना",
    "28 to 31 day months": "28 ते 31 दिवसांचे महिने",
    "Absence and half day": "गैरहजेरी आणि अर्धा दिवस",
    "Leave and holidays": "रजा आणि सुट्ट्या",
    "Joining, exit, revision": "रुजू होणे, बाहेर पडणे, पुनरीक्षण",
    "Statutory warning": "वैधानिक इशारा",
    "Attendance correction": "हजेरी दुरुस्ती",
    "Generate": "पत्रक तयार करणे",
    "Approve": "मंजुरी",
    "Pay": "पेमेंट",
    "Not a bank transfer": "हे बँक ट्रान्सफर नाही",
    "Reopen": "पुन्हा उघडणे",
    "Advance": "अ‍ॅडव्हान्स",
    "Reversal and repayment": "रिव्हर्सल आणि परतफेड",
    "Full and final": "फुल अँड फायनल",
    "Fifteen reports": "पंधरा अहवाल",
    "Notifications": "सूचना",
    "What a banner may say": "बॅनरवर काय येते",
    "Push limit": "पुशची मर्यादा",
    "Security": "सुरक्षा",
    "Practice": "सराव",
    "Close": "समारोप",
}
MR_BULLETS = {
    "Product": ["वेबवर SkillNexus ERP", "फोनवर SkillNexus", "ब्रीदवाक्य: Everything in One Ecosystem.", "विकासक: Codevizor Technologies Pvt. Ltd."],
    "Who signs in where": ["Admin, Director, Coordinator, Center Manager, Finance: वेब", "Director, Coordinator, Manager, Employee: फोन", "Finance: फोन नाही"],
    "Sign in": ["Login ID आणि पासवर्ड प्रशासक देतो", "पासवर्ड पुस्तकेत लिहित नाही", "चुकीची भूमिका म्हणजे मेनू अपरिचित दिसेल"],
    "Admin home": ["संपूर्ण संस्थेची कार्डे", "Team Management", "Device Management"],
    "Director home": ["फक्त नियुक्त केंद्रे", "डाव्या मेनूमध्ये कामे", "पगाराची अंतिम मंजुरी"],
    "Coordinator home": ["लक्ष्य कामगिरी फक्त पुष्टी झालेल्या प्रवेशांवर", "पगार पत्रक तपासतो", "व्यवस्थापकाची स्वतःची दुरुस्ती सुरू करतो"],
    "Center Manager home": ["वॉलेट, हजेरी, मोबिलायझर ट्रॅकिंग", "नमुन्यात एक प्रवेश प्रतीक्षेत", "पगार पत्रक तयार करतो"],
    "Finance home": ["छोटा मेनू", "वेब पेटी", "पेमेंट नोंदवते"],
    "Employee phone": ["हजेरी, रजा, कामे, खर्च, स्वतःचा पगार", "नवीन प्रवेश पदनामानुसार मर्यादित", "सहकाऱ्याचा पगार नाही"],
    "Designations": ["Mobilizer, Trainer, MIS, Housekeeper प्रवेश पाठवू शकतात", "Counsellor, Receptionist, Q Team, Placement Officer, Warden, Watchman पाठवू शकत नाहीत", "अन्न आणि वसतिगृह पाने तयार नाहीत"],
    "Attendance": ["Punch In आणि Punch Out", "व्यवस्थापक टीम पाहतो", "साप्ताहिक सुट्टी पगारात भरलेली असते"],
    "Routes": ["कर्मचारी मार्ग, सक्रिय मार्ग, थेट ट्रॅकिंग, प्लेबॅक", "मोबिलायझर उपस्थिती ही मोबिलायझर सूचना आहे", "GPS परवानगी सूचना परवानगीहून वेगळी आहे"],
    "Leave": ["कर्मचारी अर्ज करतो", "व्यवस्थापक निर्णय देतो", "सशुल्क आणि विनापगारी रजा पगारावर वेगळ्या परिणाम करतात"],
    "Admissions": ["पाठवा, तपासा, पुष्टी, नकार, परत", "लक्ष्य फक्त पुष्टी झालेले प्रवेश मोजते"],
    "Tasks": ["My Tasks, Assign Task, Assigned Tasks", "कर्मचाऱ्याला My Tasks दिसते", "पूर्ण झाल्यावर नेमणाऱ्याला सूचना जाते"],
    "Expenses": ["पाठवा, मंजूर, नाकारा, पैसे द्या", "पेमेंट Center Wallet मधून होते"],
    "Center Wallet": ["फक्त पेट्टी कॅश", "लेजर, हस्तांतरण, परतावा, कमी शिल्लक", "पगार नाही"],
    "Payroll settings": ["Simple किंवा professional", "खरे कॅलेंडर दिवस", "कायदेशीर नियोक्ता, सॉफ्टवेअरचे नाव नाही"],
    "Salary configuration": ["फक्त Admin किंवा Director", "प्रभावी तारीख आणि पुनरीक्षणाचे कारण", "Center Manager अडवला जातो"],
    "28 to 31 day months": ["पूर्ण हजेरी नेमका मासिक पगार देते", "₹31,000 चे उदाहरण ₹31,000 राहते"],
    "Absence and half day": ["30 दिवसांत एक गैरहजेरी: निव्वळ ₹29,966.67", "एक अर्धा दिवस: निव्वळ ₹30,483.33"],
    "Leave and holidays": ["सशुल्क रजा आणि सशुल्क सुट्टी: पूर्ण ₹31,000", "विनापगारी रजा गैरहजेरीसारखी"],
    "Joining, exit, revision": ["31 दिवसांच्या 16 तारखेला रुजू: ₹16,000", "15 तारखेला बाहेर: ₹15,000", "मध्यात पुनरीक्षण: ₹31,500"],
    "Statutory warning": ["फक्त टाकलेल्या रकमा", "₹1,800 कॉन्फिगर PF ने पूर्ण महिन्याचे निव्वळ ₹29,200", "अनुपालन प्रमाणपत्र नाही"],
    "Attendance correction": ["व्यवस्थापक कर्मचाऱ्यासाठी पाठवतो", "नंतर समन्वयक, नंतर संचालक", "व्यवस्थापकाची स्वतःची विनंती समन्वयक सुरू करतो"],
    "Generate": ["केंद्र, महिना, वर्ष निवडा", "नसलेला पगार आणि प्रलंबित दुरुस्ती सोडवा", "आधी मसुदा"],
    "Approve": ["व्यवस्थापक पाठवतो", "समन्वयक तपासतो", "संचालक कुलूपबंद करतो", "पाठवणारा मंजूर करू शकत नाही"],
    "Pay": ["Finance, एकटा किंवा गट", "प्रकार, तारीख, संदर्भ, पुरावा", "अपूर्ण पेमेंट प्रलंबित राहते"],
    "Not a bank transfer": ["SkillNexus पेमेंट नोंदवते", "पैसे बँक हलवते", "Bank Excel फाइल आहे, पेमेंट नाही"],
    "Reopen": ["संचालक, न भरलेले मंजूर पत्रक, कारण हवे", "स्नॅपशॉट राहतो", "पुन्हा मंजुरी हवी", "भरलेली ओळ पुन्हा उघडत नाही"],
    "Advance": ["विनंती, मंजुरी, Finance पेमेंट", "सुरुवातीच्या महिन्यापासून हप्ता", "वसुली देय पगारापेक्षा जास्त नाही"],
    "Reversal and repayment": ["Finance मागते, संचालक अधिकृत करतो, Finance पूर्ण करते", "रिव्हर्सलनंतर अधिकृत परतफेड चालते"],
    "Full and final": ["शेवटचा कामाचा दिवस आणि देय", "मंजुरी, Finance पेमेंट, PDF", "कर्मचारी निष्क्रिय होतो", "इतिहास राहतो"],
    "Fifteen reports": ["रजिस्टरपासून ऑडिट इतिहासापर्यंत", "PDF आणि Excel", "केंद्र मर्यादा लागू"],
    "Notifications": ["पेटी उत्पादनाच्या आत आहे", "अँड्रॉइड परवानगी वेगळी आहे", "परवानगी नकारल्याने काम बंद होत नाही"],
    "What a banner may say": ["Salary payment pending", "रक्कम नाही, बँक नाही, खाजगी तपशील नाही"],
    "Push limit": ["कोड आणि नकली चाचण्या आहेत", "फोनवर पोहोच तपासलेली नाही", "फोर्स-स्टॉप बॅनर अडवू शकतो"],
    "Security": ["केंद्र मर्यादा", "कर्मचाऱ्याला फक्त स्वतःचा पगार", "डिव्हाइस बंधन आणि रीसेट", "लॉगआउट फोन नोंद काढते"],
    "Practice": ["साइन इन करा", "पुढचा मंजूर करणारा सांगा", "वॉलेट आणि पगार वेगळे सांगा"],
    "Close": ["आवृत्ती 1.0.12+21", "पॅकेज com.codevizor.skillnexus", "Training Kit V1 जतन आहे"],
}


def mr_slide(slide):
    title, bullets, notes = slide
    return (MR_TITLES.get(title, title), MR_BULLETS.get(title, bullets), notes)


def build_decks():
    folder = ROOT / "07_Presentations"
    complete = [
        ("Complete SkillNexus ERP training", [], "Open the room."),
        ("Product", ["SkillNexus ERP on the web", "SkillNexus on the phone", "Tagline: Everything in One Ecosystem.", "Developer: Codevizor Technologies Pvt. Ltd."], "Do not call the product Param FieldTrack."),
        ("Who signs in where", ["Admin, Director, Coordinator, Center Manager, Finance: web", "Director, Coordinator, Manager, Employee: phone", "Finance: no phone"], "Project Manager is not offered for new users."),
        ("Sign in", ["Login ID and password from the administrator", "Password is never written in the manual", "Wrong role means the menu will look unfamiliar"], "Show the login screenshot."),
        ("Admin home", ["Organization cards", "Team Management", "Device Management"], "Show web-admin-dashboard."),
        ("Director home", ["Assigned centers only", "Tasks in the left menu", "Final payroll approval"], "Show director dashboard."),
        ("Coordinator home", ["Target performance uses confirmed admissions", "Verifies payroll", "Starts a manager's own correction"], "Show coordinator dashboard."),
        ("Center Manager home", ["Wallet, attendance, mobilizer tracking", "Pending admission in the demonstration", "Generates payroll"], "Show manager dashboard."),
        ("Finance home", ["Short menu", "Web inbox", "Records payment"], "Show finance dashboard."),
        ("Employee phone", ["Attendance, leave, tasks, expenses, own salary", "Admission submit is limited by designation", "No coworker salary"], "No phone screenshot exists."),
        ("Designations", ["Mobilizer, Trainer, MIS, Housekeeper may submit admissions", "Counsellor, Receptionist, Q Team, Placement Officer, Warden, Watchman may not", "Food and hostel screens are not built"], "Q Team is the on-screen label."),
        ("Attendance", ["Punch in and punch out", "Managers read the team", "Weekly off is paid in payroll"], "Do not mark a weekly off absent."),
        ("Routes", ["Employee routes, active routes, live tracking, playback", "Mobilizer presence is a mobilizer alert", "GPS permission is separate from notification permission"], "Do not change tracking while teaching notifications."),
        ("Leave", ["Employee applies", "Manager decides", "Paid and unpaid leave affect salary differently"], "Use the calculator examples."),
        ("Admissions", ["Submit, review, confirm, reject, revert", "Targets count confirmed admissions only"], "Show the manager pending admission."),
        ("Tasks", ["My Tasks, Assign Task, Assigned Tasks", "Employees receive My Tasks", "Completion notifies the assigner"], "Groups exist for director, coordinator, and manager."),
        ("Expenses", ["Submit, approve, reject, pay", "Payment uses the Center Wallet"], "Admin expense list was empty in this demonstration; the manager home showed 1 pending approval."),
        ("Center Wallet", ["Petty cash only", "Ledger, transfer, return, low balance", "Not salary"], "Show the wallet screen."),
        ("Payroll settings", ["Simple or professional", "Actual calendar days", "Legal employer, not the software name"], "SkillNexus is rejected as employer."),
        ("Salary configuration", ["Admin or Director", "Effective date and revision reason", "Center Manager is blocked"], "Say this aloud."),
        ("28 to 31 day months", ["Full attendance pays the monthly salary exactly", "₹31,000 example stays ₹31,000"], "Verified in PayrollCalculator."),
        ("Absence and half day", ["One absence in 30 days: net ₹29,966.67", "One half day: net ₹30,483.33"], "Gross ₹31,000."),
        ("Leave and holidays", ["Paid leave and paid holiday: full ₹31,000", "Unpaid leave matches an absence"], "Weekly off is paid."),
        ("Joining, exit, revision", ["Join on the 16th of a 31-day month: ₹16,000", "Exit on the 15th: ₹15,000", "Revision mid-month: ₹31,500"], "Days before joining are not absences."),
        ("Statutory warning", ["Only configured amounts", "Example configured PF ₹1,800 becomes net ₹29,200 on a full month", "Not a compliance certificate"], "Do not invent PF rates."),
        ("Attendance correction", ["Manager submits for employees", "Coordinator then director", "Manager's own request starts with the coordinator"], "Reason is mandatory. Rejection needs a reason."),
        ("Generate", ["Select center, month, year", "Resolve missing salary and pending corrections", "Draft first"], "Show November payroll screen."),
        ("Approve", ["Manager submits", "Coordinator verifies", "Director locks", "Submitter cannot approve"], "This is software, not a suggestion."),
        ("Pay", ["Finance, individual or bulk", "Mode, date, reference, proof", "Partial payment stays pending"], "Show salary payments screen."),
        ("Not a bank transfer", ["SkillNexus records the payment", "The bank moves the money", "Bank Excel is a file, not a payment"], "Repeat once."),
        ("Reopen", ["Director, unpaid approved sheet, reason required", "Snapshot kept", "Must be approved again", "Paid lines cannot reopen"], "Use reversal if paid."),
        ("Advance", ["Request, approve, Finance pays", "Installment from a start month", "Recovery cannot exceed payable salary"], "₹2,000 example nets ₹29,000."),
        ("Reversal and repayment", ["Finance requests, director authorizes, Finance executes", "Authorized repayment after reversal is allowed"], "Reconcile the ledger."),
        ("Full and final", ["Last working day and dues", "Approval, Finance payment, PDF", "Employee becomes inactive", "History remains"], "Do not delete history."),
        ("Fifteen reports", ["Register through audit history", "PDF and Excel", "Center scope applies"], "Show the register screenshot."),
        ("Notifications", ["Inbox is inside the product", "Android permission is separate", "Denied permission does not block work"], "Show the finance inbox."),
        ("What a banner may say", ["Salary payment pending", "No amount, no bank, no private detail"], "Use the captured finance text."),
        ("Push limit", ["Code and mocked tests exist", "No handset delivery was verified", "Force-stop can still block a banner"], "Do not claim phone delivery."),
        ("Security", ["Center scope", "Own salary only for employees", "Device binding and reset", "Logout removes the phone registration"], "No passwords in notes."),
        ("Practice", ["Sign in", "Name the next approver", "Separate wallet and payroll"], "Use the assessment."),
        ("Close", ["Version 1.0.12+21", "Package com.codevizor.skillnexus", "Training Kit V1 was kept"], "Questions."),
    ]
    counts = {}
    counts["complete_en"] = deck(folder / "SkillNexus ERP Complete Training - English.pptx", complete)
    mr_complete = []
    for title, bullets, notes in complete:
        mr_complete.append((
            MR_TITLES.get(title, title),
            MR_BULLETS.get(title, bullets),
            notes,
        ))
    counts["complete_mr"] = deck(folder / "SkillNexus ERP Complete Training - Marathi.pptx", mr_complete)
    management = [s for s in complete if s[0] in {
        "Complete SkillNexus ERP training", "Who signs in where", "Director home", "Coordinator home", "Center Manager home",
        "Admissions", "Tasks", "Attendance", "Routes", "Leave", "Expenses", "Center Wallet", "Attendance correction",
        "Generate", "Approve", "Notifications", "Security", "Practice", "Close",
    }]
    counts["management_en"] = deck(folder / "SkillNexus ERP Management Training - English.pptx", management)
    counts["management_mr"] = deck(folder / "SkillNexus ERP Management Training - Marathi.pptx", [mr_slide(s) for s in management])
    finance = [s for s in complete if s[0] in {
        "Complete SkillNexus ERP training", "Finance home", "Expenses", "Center Wallet", "Pay", "Not a bank transfer",
        "Reopen", "Advance", "Reversal and repayment", "Full and final", "Fifteen reports", "Notifications",
        "What a banner may say", "Push limit", "Close",
    }]
    counts["finance_en"] = deck(folder / "SkillNexus ERP Finance Team Training - English.pptx", finance)
    counts["finance_mr"] = deck(folder / "SkillNexus ERP Finance Team Training - Marathi.pptx", [mr_slide(s) for s in finance])
    payroll = [s for s in complete if s[0] in {
        "Complete SkillNexus ERP training", "Payroll settings", "Salary configuration", "28 to 31 day months",
        "Absence and half day", "Leave and holidays", "Joining, exit, revision", "Statutory warning",
        "Attendance correction", "Generate", "Approve", "Pay", "Not a bank transfer", "Reopen", "Advance",
        "Reversal and repayment", "Full and final", "Fifteen reports", "Close",
    }]
    counts["payroll_en"] = deck(folder / "SkillNexus ERP Payroll Management Training - English.pptx", payroll)
    counts["payroll_mr"] = deck(folder / "SkillNexus ERP Payroll Management Training - Marathi.pptx", [mr_slide(s) for s in payroll])
    employee = [s for s in complete if s[0] in {
        "Complete SkillNexus ERP training", "Sign in", "Employee phone", "Designations", "Attendance", "Leave",
        "Admissions", "Tasks", "Expenses", "Advance", "Full and final", "Notifications", "Push limit", "Practice", "Close",
    }]
    counts["employee_en"] = deck(folder / "SkillNexus ERP Employee Training - English.pptx", employee)
    counts["employee_mr"] = deck(folder / "SkillNexus ERP Employee Training - Marathi.pptx", [mr_slide(s) for s in employee])
    (folder / "slide_counts.json").write_text(json.dumps(counts), encoding="utf-8")


def build_readme():
    (ROOT / "README.md").write_text(
        """# SkillNexus ERP Training Kit V2

Everything in One Ecosystem.

Developed by Codevizor Technologies Pvt. Ltd.

Source reviewed: commit 6b534d1 on main. Application version 1.0.12+21. Android package com.codevizor.skillnexus.

Training Kit V1 is unchanged in `docs/training` and `docs/SkillNexus_Complete_Training_Kit.zip`.

Open `00_Index` to see which manual each role should read. Payroll examples come from the application calculator. Web pictures in `08_Actual_Screenshots` are signed-in local demonstration screens. There are no phone screenshots.

Android push is implemented and unit-tested with a mocked network. Delivery to a handset was not verified.
""",
        encoding="utf-8",
    )


def main():
    build_readme()
    for lang in ("en", "mr"):
        build_index(lang)
        build_complete(lang)
        build_payroll(lang)
        build_notifications(lang)
        build_trainer_and_sop(lang)
        build_assessment(lang)
        build_quick(lang)
        for name, where, can, cannot in ROLES:
            build_role(lang, name, where, can, cannot)
        for name, allowed, note in STAFF:
            extra = note + (" New admissions are accepted for this designation." if allowed else " New admissions are refused for this designation.")
            build_role(lang, name, "phone, Employee login", "Employee phone modules.", "Cannot open center payroll generation or another person's salary.", extra)
        for title, body, image, caption in MODULES:
            build_module(lang, title, body, image, caption)
        finance = new_doc()
        cover(finance, "Finance Team training" if lang == "en" else "Finance Team प्रशिक्षण", "Web only" if lang == "en" else "फक्त वेब", lang)
        add_p(finance, "Read the Finance Team role manual, the Salary Payment module, the Notification manual, and the reconciliation SOP. Finance does not sign in on the phone." if lang == "en" else "Finance Team भूमिका पुस्तिका, Salary Payment विभाग, सूचना पुस्तिका आणि जुळवणी SOP वाचा. Finance फोनवर साइन इन करत नाही.")
        add_figure(finance, "web-finance-dashboard.png", "Finance dashboard.", ["Web menu only."])
        add_figure(finance, "web-finance-notifications.png", "Finance inbox without salary amounts.", ["Salary payment pending."])
        save(finance, ROOT / "05_Finance_Training" / f"SkillNexus ERP Finance Training - {'English' if lang == 'en' else 'Marathi'}.docx")
    build_diagrams()
    build_samples()
    build_decks()
    print("documents written")


if __name__ == "__main__":
    main()
