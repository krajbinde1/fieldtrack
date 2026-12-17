# Builds the SkillNexus ERP training files from verified application behaviour.
from __future__ import annotations

import importlib.util
import zipfile
from pathlib import Path

HERE = Path(__file__).resolve().parent
spec = importlib.util.spec_from_file_location("kit", HERE / "_generate_kit.py")
kit = importlib.util.module_from_spec(spec)
spec.loader.exec_module(kit)
EX = kit.EX

LIMITS = (
    "These items are not separate finished screens in the reviewed source and must not be taught as available buttons: "
    "bulk salary payment on the web page, a payroll reopen form, a payroll reversal form, a bank-portal-specific Excel layout, "
    "separate statutory, center-wise, employee-wise, pending-payment, and audit report pages beyond Payroll Dashboard, Payroll History, the salary sheet PDF and Excel, Bank Excel, and the Payroll Reports audit list. "
    "Food and hostel screens are not in the application. Project Head is not offered in the role list and has no current module. "
    "The application does not calculate legal PF, ESIC, Professional Tax, TDS, gratuity, leave encashment, or notice recovery by itself."
)


def both(folder, stem, title_en, title_mr, en, mr):
    kit.emit(folder, stem + " - English", title_en, en, "en")
    kit.emit(folder, stem + " - Marathi", title_mr, mr, "mr")


def common_login(lang):
    if lang == "en":
        return kit.module(
            "Login and account",
            "A person enters the application with the Login ID and password issued by Admin or Director. The sign-in box is labeled Login ID on both the phone and the web panel.",
            "Every active user. Finance Team uses the web panel only. Employees and Center Managers use the mobile app for Punch In. Admin, Director, Center Coordinator, and Center Manager can also open the web panel.",
            "Mobile: open the application and stay on the login screen. Web: open the administration address given by your office. Both screens ask for Login ID and Password, then Sign In.",
            "An active user record, a Login ID, and a password. The phone needs an internet connection. For a new employee, the Login ID starts as the Mobile Number entered on the employee form. A later edit can change the Login ID.",
            [
                "Open the mobile application or the web administration panel.",
                "Enter the Login ID. Do not add spaces.",
                "Enter the password. The first password is the one given by the office.",
                "Press Sign In.",
                "If the account requires a password change, set a new password before continuing.",
                "Open the account menu for Profile, Account Settings, Change Password, and Logout.",
                "Use Logout when you finish, especially on a shared phone.",
            ],
            ["Login ID", "Password", "Remember Me on the web sign-in screen"],
            "The home dashboard for that role opens. A wrong password stays on the login screen.",
            "No approval. Admin or Director creates the login.",
            ["Finance Team cannot sign in on the mobile app.", "A disabled or exited user cannot sign in.", "Do not share the password."],
            "Each role sees only its own modules.",
            ["Entering a country code in the Login ID when the saved Login ID has only the mobile number.", "Using a password from an old message after it was changed."],
            ["If the credentials are rejected, ask Admin to confirm the Login ID. The employee password reset on the employee screen sets the password to the last 4 digits of the current mobile number and does not change the Login ID.", "If the phone has no internet, connect and try again.", "If location permission is later refused, Punch In cannot store a location. Allow location for the application."],
            "Log in with the training user, change the password, log out, and log in with the new password.",
            ["Q: Can I use someone else's phone? A: Only after logging out the previous person.", "Q: Does Finance Team use the phone app? A: No. Finance Team uses the web panel."],
        )
    return kit.module(
        "लॉगिन आणि खाते",
        "प्रत्येक व्यक्ती कार्यालयाने दिलेला Login ID आणि पासवर्ड वापरून अर्जात प्रवेश करते. फोन आणि वेब दोन्ही ठिकाणी रकाना Login ID आहे.",
        "प्रत्येक सक्रिय वापरकर्ता. Finance Team फक्त वेब पॅनल वापरते. कर्मचारी आणि Center Manager मोबाइल अ‍ॅपवर Punch In करतात. Admin, Director, Center Coordinator आणि Center Manager वेब पॅनलही उघडू शकतात.",
        "मोबाइल: अ‍ॅप उघडा. वेब: कार्यालयाने दिलेला प्रशासन पत्ता उघडा. दोन्ही ठिकाणी Login ID आणि Password भरून Sign In दाबा.",
        "सक्रिय वापरकर्ता, Login ID, पासवर्ड आणि इंटरनेट. नवीन कर्मचाऱ्याचा Login ID सुरुवातीला फॉर्ममधील Mobile Number असतो. नंतर तो बदलता येतो.",
        [
            "मोबाइल अ‍ॅप किंवा वेब पॅनल उघडा.",
            "Login ID भरा. स्पेस टाकू नका.",
            "पासवर्ड भरा. पहिला पासवर्ड कार्यालय देते.",
            "Sign In दाबा.",
            "पासवर्ड बदलणे आवश्यक असेल तर पुढे जाण्यापूर्वी नवीन पासवर्ड ठेवा.",
            "Logout ने काम संपवा, विशेषतः सामायिक फोनवर.",
        ],
        ["Login ID", "Password", "Remember Me"],
        "त्या भूमिकेचे डॅशबोर्ड उघडते. चुकीच्या पासवर्डने लॉगिन स्क्रीनवरच राहते.",
        "मंजुरी नाही. Admin किंवा Director लॉगिन तयार करतात.",
        ["Finance Team मोबाइल अ‍ॅपवर लॉगिन करू शकत नाही.", "निष्क्रिय वापरकर्ता लॉगिन करू शकत नाही.", "पासवर्ड शेअर करू नका."],
        "प्रत्येक भूमिका फक्त आपले मॉड्यूल पाहते.",
        ["Login ID मध्ये देश कोड टाकणे.", "पासवर्ड बदलल्यानंतर जुना संदेश वापरणे."],
        ["चुकीचा संदेश आला तर Admin कडे Login ID तपासा. कर्मचारी पानावरील पासवर्ड रीसेट सध्याच्या मोबाइल नंबरचे शेवटचे ४ अंक पासवर्ड करतो आणि Login ID बदलत नाही.", "इंटरनेट नसेल तर जोडून पुन्हा प्रयत्न करा.", "Location परवानगी नसेल तर Punch In स्थान साठवू शकत नाही."],
        "प्रशिक्षण वापरकर्त्याने लॉगिन करा, पासवर्ड बदला, Logout करा आणि नवीन पासवर्डने पुन्हा लॉगिन करा.",
        ["प्रश्न: दुसऱ्याचा फोन वापरू का? उत्तर: आधी Logout करा.", "प्रश्न: Finance Team फोन अ‍ॅप वापरते का? उत्तर: नाही, फक्त वेब पॅनल."],
    )


def attendance(lang):
    if lang == "en":
        return kit.module(
            "Attendance",
            "The application records Punch In, Punch Out, and the working duration. Status is calculated by the server.",
            "Employee and Center Manager can punch. Admin, Director, and Center Coordinator can monitor attendance for the centers they are allowed to see. Finance Team does not punch.",
            "Mobile dashboard → Attendance. Web panel → Attendance for monitoring.",
            "An active employee or Center Manager, location permission, and GPS.",
            [
                "Open Attendance.",
                "At the start of work tap Punch In. Allow location.",
                "At the end of work tap Punch Out.",
                "Read the status and the duration. Do not calculate Present yourself.",
                "Open attendance history for earlier days.",
            ],
            ["Punch In", "Punch Out", "Duration", "Status: Punched In, Present, Half Day, Absent, Leave, Weekly Off"],
            "A punch is stored with the time and, when permitted, the location. The status follows the duration rule after Punch Out.",
            "A normal punch needs no approval. A wrong or missing punch is handled only through Attendance Correction.",
            [
                "Punch In only, before Punch Out, shows Punched In.",
                "Duration of 8 hours or more (480 minutes) becomes Present.",
                "Duration of at least 4 hours and less than 8 hours (240 to 479 minutes) becomes Half Day.",
                "Less than 4 hours, or no punch on a closed working day, becomes Absent.",
                "Leave and Weekly Off already stored on the day are kept.",
                "A day is closed only when its date is before today in India time. Today is not yet a final absent day.",
                "Center Manager cannot edit the original attendance row. Use Attendance Correction.",
            ],
            "A person sees attendance allowed by their center assignment. An employee does not edit another person's attendance.",
            ["Punching out and expecting the status to ignore the hours.", "Refusing location and then reporting that the route is missing."],
            ["If Punch In fails, check internet and location permission.", "If the status looks wrong after the day is closed, submit Attendance Correction. Do not ask someone to overwrite the punch."],
            "On a training phone, Punch In, wait, Punch Out, and read the status.",
            ["Q: Is 7 hours Present? A: No. Present starts at 8 hours.", "Q: Is 4 hours Half Day? A: Yes. Half Day starts at 4 hours and stays Half Day until 8 hours."],
        )
    return kit.module(
        "उपस्थिती",
        "अर्ज Punch In, Punch Out आणि कामाचा कालावधी नोंदवतो. स्थिती सर्व्हर ठरवतो.",
        "Employee आणि Center Manager पंच करू शकतात. Admin, Director आणि Center Coordinator आपल्या सेंटरची उपस्थिती पाहू शकतात. Finance Team पंच करत नाही.",
        "मोबाइल डॅशबोर्ड → Attendance. देखरेखीसाठी वेब पॅनल → Attendance.",
        "सक्रिय कर्मचारी किंवा Center Manager, Location परवानगी आणि GPS.",
        [
            "Attendance उघडा.",
            "कामाच्या सुरुवातीला Punch In दाबा आणि Location परवानगी द्या.",
            "कामाच्या शेवटी Punch Out दाबा.",
            "स्थिती आणि कालावधी वाचा. Present स्वतः ठरवू नका.",
            "आधीच्या दिवसांसाठी history उघडा.",
        ],
        ["Punch In", "Punch Out", "Duration", "Status: Punched In, Present, Half Day, Absent, Leave, Weekly Off"],
        "पंच वेळेसह साठतो. Punch Out नंतर स्थिती कालावधीच्या नियमानुसार येते.",
        "सामान्य पंचला मंजुरी नको. चुकीचा किंवा राहिलेला पंच फक्त Attendance Correction ने दुरुस्त होतो.",
        [
            "फक्त Punch In असेल तर स्थिती Punched In.",
            "८ तास किंवा जास्त (४८० मिनिटे) म्हणजे Present.",
            "४ तास ते ८ तासांपेक्षा कमी (२४० ते ४७९ मिनिटे) म्हणजे Half Day.",
            "४ तासांपेक्षा कमी किंवा बंद कामकाजाच्या दिवशी पंच नसेल तर Absent.",
            "आधीच Leave किंवा Weekly Off असेल तर ती स्थिती राहते.",
            "आजचा दिवस अंतिम Absent होत नाही. दिवस कालच्या तारखेपूर्वी बंद होतो.",
            "Center Manager मूळ उपस्थिती ओळ संपादित करत नाही.",
        ],
        "व्यक्ती फक्त आपल्या सेंटरची परवानगी असलेली उपस्थिती पाहते.",
        ["तास कमी असताना Present अपेक्षित करणे.", "Location बंद करून रूट मागणे."],
        ["Punch In अयशस्वी झाल्यास इंटरनेट आणि Location तपासा.", "दिवस बंद झाल्यावर स्थिती चुकीची वाटली तर Attendance Correction द्या."],
        "प्रशिक्षण फोनवर Punch In, नंतर Punch Out करून स्थिती वाचा.",
        ["प्रश्न: ७ तास Present आहे का? उत्तर: नाही. Present ८ तासांपासून.", "प्रश्न: ४ तास Half Day आहे का? उत्तर: होय."],
    )


def payroll_rules(lang):
    if lang == "en":
        return [
            ("h1", "Payroll calculation used by the application"),
            ("p", "The server divides the applicable monthly salary by the actual number of calendar days in that month. A payable day counts as 2 half-units. A half day counts as 1 half-unit. If every eligible day in the slice is payable, the result is the full monthly salary, including February, a 30-day month, and a 31-day month. Otherwise the salary is the monthly salary multiplied by payable half-units and divided by calendar days times 2, rounded half up on the smallest currency unit."),
            ("p", f"Demonstration gross {EX['gross']} for March 2026, which has 31 days and Sundays on 1, 8, 15, 22 and 29. Weekly off is Sunday unless the center setting says another day. These figures follow that rule. They are training figures, not a live payroll run."),
            ("table", [
                ["Example", "Payable treatment", "Earned", "Attendance deduction"],
                ["Full month, any length", "All eligible days payable", EX["full"], "₹0.00"],
                ["March, one absent day", "One unpaid day", EX["one_absent_earned"], EX["one_absent_ded"]],
                ["March, two absent days", "Two unpaid days", EX["two_absent_earned"], EX["two_absent_ded"]],
                ["March, one half day", "One half-unit unpaid", EX["half_earned"], EX["half_ded"]],
                ["Paid leave on a working day", "Paid leave is payable", EX["full"] + " if nothing else is unpaid", "₹0.00"],
                ["Unpaid leave", "Same as one absent day", EX["one_absent_earned"], EX["one_absent_ded"]],
                ["February, 28 days, one absent", "One unpaid day in 28", EX["feb_absent_earned"], EX["feb_absent_ded"]],
                ["Leap February, 29 days, one absent", "One unpaid day in 29", EX["leap_absent_earned"], EX["leap_absent_ded"]],
                ["Joined 16 March, all later days payable", "16 payable days", EX["join"], "Balance of the month is outside employment"],
                ["Last working day 10 March, earlier days payable", "10 payable days", EX["exit"], "Days after exit are outside employment"],
                ["Salary ₹20,000.00 from 1 March and ₹40,000.00 from 16 March, all payable", "Two slices", EX["rev"], f"{EX['rev1']} then {EX['rev2']}"],
            ]),
            ("note", "Casual, sick, paid, and other leave are treated as paid leave by this payroll. Only unpaid leave is unpaid. This is the application's rule, not a legal opinion. A paid holiday and the weekly off count as payable without a punch. An unpaid holiday is unpaid unless the person actually worked. A future working day is not marked Present. Sunday remains the weekly off even if a punch exists, when Sunday is the configured weekly off."),
            ("p", "A salary advance recovery reduces net pay only up to the outstanding advance and never below zero. Recovery is posted to the advance ledger only when that salary line is fully paid. Employer statutory amounts entered by Admin do not reduce net pay. Employee statutory amounts do. The slip states that the sheet is not a legal compliance certificate. No statutory rate is stored in the application."),
        ]
    return [
        ("h1", "पगार मोजणी"),
        ("p", "सर्व्हर त्या महिन्याच्या प्रत्यक्ष कॅलेंडर दिवसांनी मासिक पगार भागतो. एक पूर्ण देय दिवस म्हणजे २ अर्धे एकक. अर्धा दिवस म्हणजे १ अर्धे एकक. सर्व पात्र दिवस देय असतील तर पूर्ण मासिक पगार मिळतो, मग महिना २८, २९, ३० किंवा ३१ दिवसांचा असो. अन्यथा रक्कम अर्ध्या एककांच्या प्रमाणात येते आणि सर्वात लहान चलन एककावर अर्धे किंवा अधिक असेल तर पुढील एककापर्यंत जाते."),
        ("p", f"प्रशिक्षण उदाहरण: मार्च २०२६, एकूण {EX['gross']}. या महिन्यात ३१ दिवस आहेत आणि रविवार १, ८, १५, २२, २९ आहेत. हे आकडे त्याच नियमाचे आहेत. हा थेट पगार चालवलेला नाही."),
        ("table", [
            ["उदाहरण", "देय दिवस", "मिळालेला पगार", "उपस्थिती कपात"],
            ["पूर्ण महिना", "सर्व दिवस देय", EX["full"], "₹0.00"],
            ["मार्च, एक गैरहजर", "एक अवैतनिक दिवस", EX["one_absent_earned"], EX["one_absent_ded"]],
            ["मार्च, दोन गैरहजर", "दोन अवैतनिक दिवस", EX["two_absent_earned"], EX["two_absent_ded"]],
            ["मार्च, एक अर्धा दिवस", "एक अर्धे एकक अवैतनिक", EX["half_earned"], EX["half_ded"]],
            ["सशुल्क रजा", "देय", "इतर कपात नसेल तर " + EX["full"], "₹0.00"],
            ["विनापगारी रजा", "एका गैरहजेरीसारखी", EX["one_absent_earned"], EX["one_absent_ded"]],
            ["फेब्रुवारी २८, एक गैरहजर", "२८ पैकी एक अवैतनिक", EX["feb_absent_earned"], EX["feb_absent_ded"]],
            ["लीप फेब्रुवारी २९, एक गैरहजर", "२९ पैकी एक अवैतनिक", EX["leap_absent_earned"], EX["leap_absent_ded"]],
            ["१६ मार्चला रुजू, पुढे सर्व देय", "१६ देय दिवस", EX["join"], "रुजू होण्यापूर्वीचे दिवस नोकरीबाहेर"],
            ["शेवटचा कामाचा दिवस १० मार्च", "१० देय दिवस", EX["exit"], "यानंतरचे दिवस नोकरीबाहेर"],
            ["१ मार्च ₹20,000.00 आणि १६ मार्च ₹40,000.00", "दोन भाग", EX["rev"], f"{EX['rev1']} नंतर {EX['rev2']}"],
        ]),
        ("note", "Casual, Sick, Paid आणि Other रजा हा पगार सशुल्क मानतो. फक्त Unpaid रजा अवैतनिक आहे. हा अर्जाचा नियम आहे, कायदेशीर मत नाही. साप्ताहिक सुट्टी आणि सशुल्क सुट्टीला पंच नको. न भरलेला पगार शून्याखाली जात नाही. आगाऊ वसुलीची नोंद फक्त तो पगार पूर्ण भरला गेल्यावर लेजरमध्ये जाते."),
    ]


def payroll_manual(lang):
    blocks = []
    if lang == "en":
        blocks += [
            ("h1", "Who uses payroll"),
            ("table", [
                ["Screen", "Who can open it", "What they may do"],
                ["Payroll Dashboard", "Admin, Director, Center Coordinator, Center Manager", "See totals for allowed centers and the selected month"],
                ["Payroll Settings", "Admin, Director", "Choose Simple or Professional structure for a center and an effective month"],
                ["Employee Salary", "Admin, Director", "Enter or revise salary. Center Manager cannot"],
                ["Bank Details", "Admin, Director, Finance Team", "Store account details. Employees do not see other people's accounts"],
                ["Holiday Calendar", "Admin, Director, Center Coordinator, Center Manager", "Add a center holiday"],
                ["Attendance Correction", "All payroll roles except Finance Team", "Request or decide, according to role"],
                ["Generate Monthly Payroll", "Center Manager and Admin", "Build the draft for a finished month"],
                ["Salary Approvals", "Center Coordinator, Director, Admin", "Verify or give final approval"],
                ["Salary Payments", "Finance Team records payment. Admin and Director can open the list", "Only Finance Team can press Record payment successfully"],
                ["Salary Advance", "Employee, Center Manager, Center Coordinator, Director, Admin, Finance Team", "Request, approve, or pay according to role"],
                ["Advance Ledger", "Roles other than the ordinary employee viewing only their own advance", "See recovery entries"],
                ["Full & Final Settlement", "Center Manager or Coordinator starts it; Coordinator and Director decide; Finance Team pays", "Amounts for gratuity, leave, and notice stay zero until entered"],
                ["Payroll Reports", "Everyone who can open Payroll", "The screen shows an audit list, not a set of separate report pages"],
                ["My Salary on mobile", "Employee", "Own slips and own advance only"],
            ]),
            ("note", LIMITS),
            ("h1", "Payroll Dashboard"),
            ("p", "Web: Payroll Management → Payroll → Payroll Dashboard. Choose the month and year. The dashboard shows employee counts, missing salary configuration, gross, attendance deductions, advance recovery, net payable, pending corrections, pending approvals, approved and paid amounts, pending payments, and outstanding advances for the centers that person may see. Director is limited to directed centers. Admin sees the organization. Finance Team does not get this dashboard; Finance Team lands on Salary Payments."),
            ("h1", "Center payroll settings"),
            ("steps", [
                "Sign in as Admin or Director.",
                "Open Payroll → Payroll Settings, or open the center and use Payroll Settings.",
                "Select the center. A director must be assigned to that center.",
                "Choose Simple Salary Structure or Professional Salary Structure.",
                "Set the effective month. Earlier approved payroll is not rewritten.",
                "Set the weekly off. Sunday is the default.",
                "Enter the legal employer name. The application rejects the old product name as the employer name.",
                "Save. Each center can use a different structure.",
            ]),
            ("p", "Simple structure uses one monthly gross. Professional structure uses Basic Salary, HRA, Special Allowance, and other allowance fields. Those components must add up to the monthly gross. Statutory boxes are amounts entered for the month. They are not rates and they are not a compliance certificate."),
            ("h1", "Employee salary and bank details"),
            ("steps", [
                "Open Team Management → Users / Employees → Edit.",
                "Use Salary Details. This action is for Admin and Director.",
                "Enter the monthly salary or the professional components, the effective date, and the reason for a revision.",
                "Save. The old salary row remains for earlier dates.",
                "Use Bank Details for account holder, bank name, account number, confirm account number, IFSC, and branch.",
                "The account number is masked outside payment and export.",
            ]),
            ("note", "Center Manager cannot add or edit salary configuration. Training documents use fictional banks only."),
            ("h1", "Attendance correction"),
            ("p", "Path on the web: Payroll → Attendance Correction. The mobile path is Payroll Management → Attendance Correction, and the mobile button is Submit yesterday as present. The mobile screen sends yesterday as Present with 09:00 and 18:00. Use the web form when the date, status, or punch times must be chosen."),
            ("steps", [
                "Center Manager selects the employee, date, requested status, corrected Punch In, corrected Punch Out, and reason. The Center Manager cannot edit the original attendance.",
                "The request waits for the Center Coordinator. If the center has no coordinator, the application stops. It does not skip to the Director.",
                "The Coordinator verifies and approves or rejects.",
                "The Director gives the final approval or rejects.",
                "An approved correction is kept beside the original attendance. The original punch is not replaced.",
                "The Center Manager's own correction is started by the Center Coordinator.",
                "A person cannot approve their own request.",
                "After payroll for that month is approved, the correction cannot be used to change that locked payroll.",
            ]),
            ("h1", "Generate the monthly salary sheet"),
            ("steps", [
                "Center Manager opens Generate Monthly Payroll and selects the center, month, and year. On mobile the button Calculate last month draft uses the previous month.",
                "Resolve missing salary configuration and pending attendance corrections. Final submission is blocked while those remain.",
                "Generate the draft. Review each employee, payable days, attendance deduction, earnings, advance recovery, deductions, and net payable.",
                "The configured monthly salary is read-only on this screen.",
                "Recalculate while the run is still a draft if attendance or a correction changed.",
                "Submit. The status becomes pending coordinator.",
                "A draft can be prepared before month end, but final submission of an open month needs a Director early-submission reason.",
            ]),
            ("h1", "Approval and payment"),
            ("p", "Statuses shown on screen, with underscores turned into spaces: draft, pending coordinator, pending director, approved pending payment, partially paid, paid, rejected, returned."),
            ("steps", [
                "Center Coordinator opens Salary Approvals, checks the sheet, and approves or returns it.",
                "Director opens Salary Approvals and gives the final approval or returns it.",
                "Approved payroll is locked as a snapshot. Paid payroll is not overwritten.",
                "Finance Team opens Salary Payments, enters Mode, Reference, and Date, and presses Record payment for one employee.",
                "The payment cannot exceed the outstanding approved net. A repeated reference for the same line does not create a second payment.",
                "Zero net needs no payment.",
                "There is no Select all button for bulk payment on the web page. Bulk payment exists in the service used by the finance API and must be taught as unavailable on the current web screen.",
                "Bank Excel is available to Finance Team from the approved run. It is a generic sheet with holder, account, IFSC, and amount. It does not send money to a bank.",
                "Admin or Director may see Record payment on Salary Payments. The server accepts the payment only from Finance Team.",
            ]),
            ("h1", "Salary slip"),
            ("p", "After the salary line is paid, the employee opens My Salary on the mobile app, selects the month, and can view or download the slip. The slip shows earnings, attendance deduction, advance recovery, statutory amounts that were entered, other deductions, and net salary. An employee cannot open another employee's slip."),
            ("h1", "Salary advance"),
            ("p", "The employee submits the amount and reason. Center Manager approves the team request, then Center Coordinator, then Director. Finance Team records the payment with a reference. Recovery begins in the selected month, either in full or in installments. A Center Manager's own request skips the manager step and starts with the Coordinator. The approved amount and the recovery plan are fixed at approval. Proposed recovery is not the same as money already recovered. The ledger receives a recovery entry only when the related salary is fully paid."),
            ("p", "Training examples, using the recovery rule and not a live payment: a ₹5,000.00 advance recovered in one month deducts ₹5,000.00 from that month if net pay can cover it. A ₹10,000.00 advance in four installments deducts ₹2,500.00 a month. If net pay can cover only ₹800.00, ₹800.00 is recovered and ₹1,700.00 of that installment stays outstanding. On exit, the outstanding advance is a deduction on the settlement only when the settlement includes it."),
            ("h1", "Full and final settlement"),
            ("p", "Center Manager starts Full & Final Settlement with the employee, last working date, and reason. Center Coordinator verifies. Director approves. Finance Team records the payment. The Center Manager's own settlement is started by the Coordinator. Pending salary can be included. Gratuity, leave encashment, and notice recovery stay zero until an authorized person enters an amount. They are not automatic. The old salary and attendance history remains."),
            ("h1", "Separation from Center Wallet"),
            ("p", "Salary payment, salary advance payment, and settlement payment do not change the center wallet balance. Wallet fund allocation is an Admin action under Center Wallet. Expense payment after Director approval is a separate Finance Team action on Expenses. Do not record a salary in the wallet and do not record a wallet expense as salary."),
        ]
    else:
        blocks += [
            ("h1", "पगार कोण वापरतो"),
            ("p", "Admin आणि Director पगार रचना, कर्मचारी पगार, बँक तपशील आणि सुट्ट्या ठेवतात. Center Manager पगार तयार करतो, पण पगार रचना बदलत नाही. Center Coordinator तपासतो. Director अंतिम मंजुरी देतो. Finance Team Record payment दाबून भरणा नोंदवतो. कर्मचारी फक्त My Salary मध्ये आपली स्लिप आणि आपला अ‍ॅडव्हान्स पाहतो."),
            ("note", "वेब पेजवर एकाच कर्मचाऱ्याचा भरणा नोंदवता येतो. सर्वांसाठी एकत्र भरणा दाबाची वेब स्क्रीन नाही. वेगळे वैधानिक अहवाल पान नाहीत. अन्न आणि वसतिगृह पाने नाहीत. कायदेशीर पीएफ, ईएसआयसी, व्यावसायिक कर, टीडीएस, ग्रॅच्युइटी किंवा रजा रोखे अर्ज स्वतः काढत नाही."),
            ("h1", "पगार डॅशबोर्ड"),
            ("p", "वेब: Payroll Management → Payroll → Payroll Dashboard. महिना आणि वर्ष निवडा. परवानगी असलेल्या सेंटरचे एकूण, गहाळ पगार, कपात, निव्वळ रक्कम, प्रलंबित दुरुस्ती आणि प्रलंबित मंजुरी दिसतात. Director फक्त आपल्या सेंटरपुरता मर्यादित आहे. Finance Team थेट Salary Payments वर येते."),
            ("h1", "सेंटर पगार सेटिंग"),
            ("steps", [
                "Admin किंवा Director म्हणून लॉगिन करा.",
                "Payroll → Payroll Settings उघडा.",
                "सेंटर निवडा.",
                "Simple Salary Structure किंवा Professional Salary Structure निवडा.",
                "प्रभावी महिना आणि Weekly Off ठेवा. डीफॉल्ट रविवार.",
                "कायदेशीर नियोक्त्याचे नाव भरा. जुन्या उत्पादनाचे नाव नियोक्ता म्हणून स्वीकारले जात नाही.",
                "जतन करा. वेगवेगळ्या सेंटरला वेगळी रचना असू शकते.",
            ]),
            ("h1", "कर्मचारी पगार आणि बँक"),
            ("steps", [
                "Team Management → Employees → Edit उघडा.",
                "Salary Details वापरा. ही क्रिया Admin आणि Director साठी आहे.",
                "मासिक पगार, प्रभावी तारीख आणि बदलाचे कारण भरा.",
                "जतन करा. जुनी पगार ओळ आधीच्या तारखांसाठी राहते.",
                "Bank Details मध्ये खातेदाराचे नाव, बँक, खाते क्रमांक, Confirm Account Number, IFSC आणि शाखा भरा.",
            ]),
            ("note", "Center Manager पगार रचना बदलू शकत नाही. प्रशिक्षणात काल्पनिक बँक तपशीलच वापरा."),
            ("h1", "उपस्थिती दुरुस्ती"),
            ("p", "वेब: Payroll → Attendance Correction. मोबाइल बटण Submit yesterday as present कालचा दिवस Present आणि वेळ 09:00 ते 18:00 पाठवते. तारीख किंवा वेळ निवडायची असेल तर वेब फॉर्म वापरा."),
            ("steps", [
                "Center Manager कर्मचारी, तारीख, मागितलेली स्थिती, दुरुस्त Punch In, Punch Out आणि कारण भरतो. मूळ उपस्थिती बदलत नाही.",
                "विनंती Center Coordinator कडे जाते. Coordinator नसेल तर अर्ज थांबतो. Director कडे थेट जात नाही.",
                "Coordinator तपासतो. Director अंतिम मंजुरी देतो.",
                "मंजूर दुरुस्ती मूळ पंचाशेजारी राहते.",
                "Center Manager ची स्वतःची दुरुस्ती Coordinator सुरू करतो.",
                "कोणी स्वतःची विनंती मंजूर करत नाही.",
                "महिन्याचा पगार मंजूर झाल्यावर तो बंद पगार बदलता येत नाही.",
            ]),
            ("h1", "मासिक पगार तयार करणे"),
            ("steps", [
                "Center Manager Generate Monthly Payroll उघडतो. मोबाइलवर Calculate last month draft मागील महिना वापरतो.",
                "गहाळ पगार आणि प्रलंबित दुरुस्ती संपवा. त्या शिवाय अंतिम सादरीकरण थांबते.",
                "मसुदा तपासा. मासिक पगार या पानावर बदलता येत नाही.",
                "Submit केल्यावर स्थिती pending coordinator होते.",
                "महिना संपण्यापूर्वी अंतिम सादरीकरणाला Director चे early-submission कारण लागते.",
            ]),
            ("h1", "मंजुरी आणि भरणा"),
            ("p", "पानावरील स्थिती: draft, pending coordinator, pending director, approved pending payment, partially paid, paid, rejected, returned."),
            ("steps", [
                "Center Coordinator Salary Approvals मध्ये तपासतो.",
                "Director अंतिम मंजुरी देतो.",
                "मंजूर पगार स्नॅपशॉट म्हणून बंद होतो.",
                "Finance Team Salary Payments मध्ये Mode, Reference आणि Date भरून Record payment दाबते.",
                "रक्कम उर्वरित मंजूर निव्वळ रकमेपेक्षा जास्त असू शकत नाही.",
                "वेब पानावर सर्वांचा एकत्र भरणा नाही.",
                "Bank Excel फक्त Finance Team ला मंजूर पगारावर दिसते. तो फाइल बँकेत पैसे पाठवत नाही.",
                "Admin किंवा Director बटण पाहू शकतात, पण सर्व्हर भरणा फक्त Finance Team कडून घेतो.",
            ]),
            ("h1", "पगार स्लिप, अ‍ॅडव्हान्स आणि अंतिम देय"),
            ("p", "पगार भरला गेल्यावर कर्मचारी My Salary मध्ये आपली स्लिप पाहतो. अ‍ॅडव्हान्स कर्मचारी → Center Manager → Center Coordinator → Director → Finance Team भरणा असा जातो. Center Manager चा स्वतःचा अ‍ॅडव्हान्स Coordinator पासून सुरू होतो. वसुली लेजरवर तेव्हाच जाते जेव्हा तो पगार पूर्ण भरला जातो. Full & Final Settlement Center Manager सुरू करतो, Coordinator तपासतो, Director मंजूर करतो आणि Finance Team भरणा नोंदवते. ग्रॅच्युइटी, रजा रोखे आणि नोटीस वसुली शून्य राहतात जोपर्यंत अधिकृत रक्कम भरली जात नाही."),
            ("h1", "Center Wallet पासून वेगळे"),
            ("p", "पगार, अ‍ॅडव्हान्स आणि अंतिम देय Center Wallet ची शिल्लक बदलत नाहीत. वॉलेटमध्ये निधी Admin भरतो. खर्चाचा भरणा वेगळ्या Expenses पानावर Finance Team नोंदवते."),
        ]
    blocks += payroll_rules(lang)
    return blocks


def finance_manual(lang):
    if lang == "en":
        body = [
            ("h1", "Finance Team responsibilities that exist"),
            ("p", "Finance Team signs in on the web panel only. The sidebar contains Main Dashboard, Assigned Centers, Expenses, Payment Reports, and Payroll. Finance Team does not punch, does not use the mobile app, does not approve a salary amount, and does not add money to a Center Wallet."),
            ("h2", "Expenses"),
            ("steps", [
                "Open Expenses after the Director has approved a claim.",
                "Check the amount, center, category, and documents.",
                "Record the payment with the payment mode and reference.",
                "If the expense was already settled from the Center Wallet, do not record a second payment.",
            ]),
            ("h2", "Salary, advance, and settlement"),
            ("steps", [
                "Open Payroll. The landing section is Salary Payments.",
                "Open an approved run. Status must be approved pending payment or partially paid.",
                "Enter Mode, Reference, and Date. Press Record payment on one employee line.",
                "Download Bank Excel for the approved run when the bank details are complete. Missing bank details must be completed by Admin or Director before a reliable export.",
                "For an approved advance, record the advance payment from Salary Advance. This is not a salary payment and not a wallet debit.",
                "For an approved settlement, record the settlement payment from Full & Final Settlement.",
                "Open Advance Ledger to see a recovery after the related salary line is fully paid.",
            ]),
            ("note", "Recording a payment stores the reference. It does not start a bank transfer. Bulk payment, reopen, and reversal have service support but no dedicated buttons on this web page."),
            ("h1", "What Finance Team does not do"),
            ("bullets", [
                "Add Funds is Admin only. Finance Team cannot open it.",
                "Center Wallet overview, ledger, transfers, and returns are for Admin, Director, Center Coordinator, and Center Manager.",
                "Finance Team does not change salary configuration or approve the salary sheet.",
                "Finance Team does not approve attendance corrections.",
            ]),
        ]
    else:
        body = [
            ("h1", "Finance Team ची प्रत्यक्ष कामे"),
            ("p", "Finance Team फक्त वेब पॅनल वापरते. बाजूच्या यादीत Main Dashboard, Assigned Centers, Expenses, Payment Reports आणि Payroll आहेत. ही भूमिका पंच करत नाही, मोबाइल अ‍ॅप वापरत नाही, पगाराची रक्कम मंजूर करत नाही आणि Center Wallet मध्ये पैसे भरत नाही."),
            ("h2", "खर्च"),
            ("steps", [
                "Director ने मंजूर केलेला खर्च Expenses मध्ये उघडा.",
                "रक्कम, सेंटर, प्रकार आणि कागद तपासा.",
                "Payment mode आणि reference सह भरणा नोंदवा.",
                "खर्च आधीच Center Wallet मधून मिटला असेल तर दुसरा भरणा नोंदवू नका.",
            ]),
            ("h2", "पगार, अ‍ॅडव्हान्स आणि अंतिम देय"),
            ("steps", [
                "Payroll उघडा. पहिले पान Salary Payments आहे.",
                "मंजूर पगार उघडा. स्थिती approved pending payment किंवा partially paid असावी.",
                "Mode, Reference आणि Date भरा. एका कर्मचाऱ्यावर Record payment दाबा.",
                "बँक तपशील पूर्ण असतील तर Bank Excel डाउनलोड करा. फाइल पैसे पाठवत नाही.",
                "मंजूर अ‍ॅडव्हान्सचा भरणा Salary Advance मधून नोंदवा.",
                "मंजूर सेटलमेंटचा भरणा Full & Final Settlement मधून नोंदवा.",
                "संबंधित पगार पूर्ण भरला गेल्यावर Advance Ledger मध्ये वसुली पहा.",
            ]),
            ("note", "भरणा नोंदवणे म्हणजे बँक ट्रान्सफर सुरू करणे नाही. एकत्र भरणा, पुन्हा उघडणे आणि उलटाफेर यांची वेब बटणे नाहीत."),
            ("h1", "Finance Team काय करत नाही"),
            ("bullets", [
                "Add Funds फक्त Admin.",
                "Center Wallet पाने Finance Team ला नाहीत.",
                "पगार रचना किंवा पगार मंजुरी Finance Team करत नाही.",
                "उपस्थिती दुरुस्ती Finance Team मंजूर करत नाही.",
            ]),
        ]
    return common_login(lang) + body + payroll_manual(lang)[-8:]


def operations(lang):
    if lang == "en":
        return [
            kit.module(
                "Center management",
                "A center is the workplace boundary for people, attendance, admissions, wallet, and payroll.",
                "Admin creates centers and can see every center. Director, Center Coordinator, Center Manager, and Finance Team see only assigned centers.",
                "Web panel → Organization → Center Dashboard. People → Team Management is the staff list. Admin selects a center before Field Operations menus appear.",
                "Admin login.",
                ["Open Organization → Center Dashboard.", "Create the center and enter its name and scheme details.", "Assign the Center Coordinator and Center Manager.", "Admin must select that center before center-specific menus such as Attendance, Admissions, Leave Requests, and Employee Routes appear.", "Save and confirm the center appears only for the assigned people."],
                ["Center name", "Scheme", "Coordinator", "Manager"],
                "Assigned users see that center. Unassigned users do not.",
                "Assignment is done by Admin. It is not an approval chain.",
                ["One user may be limited to one center or assigned to more than one.", "Director is not organization-wide."],
                "A coordinator cannot open an unassigned center.",
                ["Creating a center and forgetting the coordinator, which later blocks attendance correction."],
                ["If a center is missing from a dashboard, check the assignment before creating a duplicate."],
                "Create a training center and assign one coordinator and one manager.",
                ["Q: Can a manager see every center? A: No, only managed centers."],
            ),
            kit.module(
                "Team management",
                "Employees are created once and then given a designation and a center.",
                "Admin and Director create and edit employees. Center Manager can view the team for the managed center. The manager cannot set salary.",
                "Web panel → Team Management → Employees. Mobile team tiles are for viewing the assigned team.",
                "A center exists.",
                ["Create the employee with name, Mobile Number, designation, and center. The first Login ID is that Mobile Number.", "Set the login to active and share the first password through the office process.", "A password reset on this screen sets the password to the last 4 digits of the current mobile number. It does not change the Login ID.", "To stop access, mark the person inactive. Do not delete a person who has attendance or payroll history.", "Set Last Working Date when the person exits."],
                ["Full name", "Mobile number", "Designation", "Center", "Status", "Last Working Date"],
                "The person can sign in and sees the employee app. Designation does not create a second login role.",
                "No separate approval. Salary is a different Admin or Director action.",
                ["Designations are Trainer, Mobilizer, Food & Hostel Supervisor, Housekeeper, Q Team, Counsellor, Receptionist, MIS, Placement Officer, Warden, and Watchman.", "Only Trainer, Mobilizer, Housekeeper, and MIS can submit admissions.", "Food and hostel permissions are reserved. Those screens are not available."],
                "An employee cannot open Team Management administration.",
                ["Treating a designation as a different password role.", "Deleting history."],
                ["If login fails, confirm the user is active and the mobile number matches."],
                "Create a fictional training employee and sign in as that employee.",
                ["Q: Does Counsellor submit admissions? A: No."],
            ),
            kit.module(
                "Routes and live tracking",
                "While an employee is punched in, the mobile app can send location points for the active route.",
                "The employee uses the phone. Supervisors open Active Routes and history for their centers.",
                "Mobile → Active Routes or the tracking screen shown after Punch In. Web or supervisor views → route history and playback.",
                "Punch In, GPS, and location permission, including background location where the phone asks for it.",
                ["Punch In.", "Keep location permission allowed.", "The supervisor opens the active route and reads the last known location.", "After Punch Out, open Route History and use playback speed only to review the stored points."],
                ["Active route", "Last known location", "Playback speed"],
                "Stored points can be reviewed. The map cannot show a point that the phone did not send.",
                "No approval.",
                ["Tracking depends on the phone permission and network.", "Do not expect a route for a person who has not punched in."],
                "Supervisors see assigned centers only.",
                ["Turning off GPS and expecting a live dot."],
                ["If the last point is old, ask the employee to check permission and network. Do not invent a location."],
                "Punch In on a training phone outdoors and confirm a point appears for the supervisor.",
                ["Q: Can playback create missing points? A: No."],
            ),
            kit.module(
                "Leave",
                "An employee asks for leave. The supervisor approves or rejects it. Approved leave is stored on attendance.",
                "Employee submits. Center Manager and the assigned supervisors decide according to the leave screen.",
                "Mobile → Leave.",
                "An active employee.",
                ["Open Leave.", "Choose the type: Casual, Sick, Paid, Unpaid, or Other.", "Enter the dates and reason and submit.", "The approver approves or rejects.", "The employee reads the status in leave history."],
                ["Leave type", "Dates", "Reason", "Status"],
                "Approved leave appears on attendance. Payroll treats Casual, Sick, Paid, and Other as paid, and Unpaid as unpaid.",
                "Submission then approval.",
                ["Do not describe this as a statutory leave balance. The application stores the request and the decision."],
                "An employee sees their own requests.",
                ["Choosing Paid when the day should be unpaid."],
                ["If the day still shows Absent, confirm the leave was approved for that date."],
                "Submit one unpaid and one paid training request and compare the payroll effect on paper using the examples.",
                ["Q: Does sick leave reduce salary in this application? A: No. Only Unpaid leave is unpaid in payroll."],
            ),
            kit.module(
                "Admissions",
                "Selected designations submit a learner admission. A reviewer confirms, rejects, or reverts it.",
                "Trainer, Mobilizer, Housekeeper, and MIS can submit. Other designations cannot. Review is done by the center supervisors who have the admissions screens.",
                "Mobile → Admissions. Web admissions screens are available to the roles that already manage admissions.",
                "The designation must be allowed to submit, and the center must be assigned.",
                ["Open a new admission.", "Complete the form. A draft can be saved before submission.", "Submit.", "The reviewer confirms, rejects, or reverts.", "Track the status. Upload only the documents the form asks for."],
                ["Learner details", "Center", "Draft", "Submitted", "Confirmed", "Rejected", "Reverted"],
                "A confirmed admission counts for the center and the employee who submitted it.",
                "Submit, then review.",
                ["Counsellor, Receptionist, Q Team, Placement Officer, Warden, Watchman, and Food & Hostel Supervisor do not submit admissions."],
                "Center-wise lists follow the user's centers.",
                ["Submitting from a designation that the server rejects."],
                ["If Submit is refused, check the designation before repeating the form."],
                "Submit one training admission as Mobilizer and confirm it as the assigned reviewer.",
                ["Q: Can every employee admit a learner? A: No."],
            ),
            kit.module(
                "Admission targets",
                "Supervisors assign a monthly target. The application can show the weekly split and achievement.",
                "Director, Center Coordinator, and Center Manager for their centers.",
                "Admissions → Targets.",
                "The employee and center exist.",
                ["Open targets.", "Select the month, center, and employee.", "Enter the monthly target.", "Save and review achievement against confirmed admissions."],
                ["Month", "Employee", "Target", "Achievement"],
                "The target is visible to the assigned supervisors and can be compared with admissions.",
                "Assignment by the supervisor. It is not a learner approval.",
                ["Use the target already shown by the screen. Do not invent an extra weekly rule."],
                "Employees see their own target where the app shows it. They do not assign targets.",
                ["Assigning a target to a person in another center."],
                ["If the employee is missing, check the center assignment."],
                "Assign a small training target and compare it with one confirmed admission.",
                ["Q: Does a target confirm an admission? A: No."],
            ),
            kit.module(
                "Tasks",
                "A supervisor assigns work and the assigned person completes it.",
                "Director assigns to Center Managers of directed centers. Center Coordinator assigns to Center Managers of coordinated centers. Center Manager assigns to employees of the managed center. The assigned person completes the task. Admin does not have the task assignment pages.",
                "Mobile → Tasks, My Tasks, or Assign Task. The same names appear in the web task pages for roles that have them.",
                "The assignee belongs to the center.",
                ["Open Assign Task.", "Enter title, description, employee, due date, and priority.", "Save.", "The employee opens My Tasks and marks the task complete.", "Overdue starts after the due date. A task due today is not overdue."],
                ["Title", "Description", "Assigned by", "Assigned employee", "Due date", "Priority", "Status"],
                "The assignee sees the task and the assigner sees its status.",
                "No second approval after completion.",
                ["Only the assignee completes the task.", "Admin is not part of this chain."],
                "A task does not cross into an unassigned center.",
                ["Completing a task for someone else.", "Treating today as overdue."],
                ["If the employee cannot see the task, confirm it was assigned to that person."],
                "Assign one task and complete it from the employee login.",
                ["Q: Can a manager assign a task to any center? A: No, only the managed center."],
            ),
            kit.module(
                "Expenses",
                "A claim moves from the employee to the Center Manager, then the Center Coordinator, then the Director. Finance Team records payment after Director approval.",
                "Employee or Mobilizer submits. Center Manager, Center Coordinator, and Director approve in that order. Finance Team pays. Admin does not replace Finance Team for the payment.",
                "Web → Expenses. The list tabs are Pending Payment, Approved, Rejected, Paid, and History. Mobile uses the Expenses tile.",
                "A center and a category.",
                ["Create the expense with category, amount, and documents.", "Submit.", "Center Manager approves or rejects.", "Center Coordinator approves or rejects.", "Director approves or rejects.", "Finance Team records the payment reference.", "If the expense uses the wallet, the wallet settlement is the payment. Do not pay it again."],
                ["Category", "Amount", "Documents", "Status", "Payment reference"],
                "The claim ends as paid or rejected. The wallet balance changes only when the expense is a wallet expense.",
                "Employee → Center Manager → Center Coordinator → Director → Finance Team payment.",
                ["Do not skip an approver.", "A rejected claim needs a new submission or the correction path the screen provides."],
                "Approvers see their centers. An employee sees their own claims.",
                ["Asking Finance Team to pay before Director approval.", "Paying a wallet expense a second time."],
                ["If the claim is not in the finance queue, read the current status. It may still be with a manager, coordinator, or director."],
                "Submit a small training expense and walk it through each approval without using production money.",
                ["Q: Can Finance Team approve the amount? A: Finance Team records payment after approval. Finance Team is not the amount approver."],
            ),
            kit.module(
                "Center Wallet",
                "The wallet holds center funds. Available balance is posted money. Pending expenses are not yet posted. The ledger shows posted credits and debits.",
                "Admin adds funds. Director, Center Coordinator, and Center Manager can view the wallet for their centers. Finance Team has no wallet pages.",
                "Web → Center Wallet. The page tabs are Overview, Add Funds, Fund Transfer History, Fund Returns, Wallet Ledger, and Wallet Reports. Add Funds is shown to Admin.",
                "A center exists. Admin is required to add funds.",
                ["Admin opens Add Funds, selects the center, amount, date, mode, and reference, then saves.", "The overview shows the available balance.", "Pending expenses are shown separately from the posted balance.", "Open Wallet Ledger to read each posted credit or debit, including UTR or reference.", "Download the ledger from the ledger page.", "A reversal is an authorized correction of a posted wallet entry. It is not a salary action."],
                ["Available balance", "Pending expenses", "Balance after pending expenses", "Last fund received", "UTR", "Ledger"],
                "A posted credit increases the wallet. A posted expense debit decreases it. A pending expense does not decrease the posted balance until it is posted.",
                "Admin posts funds. Expense approval is a different workflow. Director can view but cannot add funds.",
                ["Salary never debits this wallet.", "Do not teach Finance Team as the fund allocator."],
                "Users see assigned centers only. Admin sees all.",
                ["Treating pending expenses as already deducted from the posted balance.", "Recording salary in the wallet."],
                ["If the balance looks short, open the ledger and separate pending rows from posted rows."],
                "On a training center, read the overview and download the ledger. Do not add production funds.",
                ["Q: Who presses Add Funds? A: Admin."],
            ),
        ]
    return [
        kit.module(
            "सेंटर व्यवस्थापन",
            "सेंटर ही कर्मचारी, उपस्थिती, प्रवेश, वॉलेट आणि पगार यांची सीमा आहे.",
            "Admin सेंटर तयार करतो आणि सर्व पाहतो. Director, Center Coordinator, Center Manager आणि Finance Team फक्त नेमलेली सेंटर पाहतात.",
            "वेब पॅनल → Centers.",
            "Admin लॉगिन.",
            ["Centers उघडा.", "सेंटर आणि योजना तपशील भरा.", "Center Coordinator आणि Center Manager नेमा.", "जतन करा."],
            ["Center name", "Scheme", "Coordinator", "Manager"],
            "नेमलेल्या वापरकर्त्यांना सेंटर दिसते.",
            "ही नेमणूक Admin करतो.",
            ["एक वापरकर्ता एक किंवा अधिक सेंटर पाहू शकतो.", "Director संपूर्ण संस्थेचा वापरकर्ता नाही."],
            "Coordinator न नेमलेले सेंटर उघडू शकत नाही.",
            ["Coordinator न नेमल्याने पुढे उपस्थिती दुरुस्ती थांबते."],
            ["सेंटर दिसत नसेल तर नेमणूक तपासा."],
            "प्रशिक्षण सेंटर तयार करून एक coordinator आणि एक manager नेमा.",
            ["प्रश्न: मॅनेजर सर्व सेंटर पाहतो का? उत्तर: नाही."],
        ),
        kit.module(
            "टीम व्यवस्थापन",
            "कर्मचारी एकदा तयार होतो आणि त्याला पदनाम व सेंटर मिळते.",
            "Admin आणि Director कर्मचारी तयार करतात. Center Manager टीम पाहतो, पगार ठेवत नाही.",
            "वेब → Team Management → Employees.",
            "सेंटर असावे.",
            ["नाव, मोबाइल, पदनाम आणि सेंटर भरा.", "लॉगिन सक्रिय करा.", "पहिला पासवर्ड कार्यालय देते.", "इतिहास असेल तर वापरकर्ता हटवू नका. निष्क्रिय करा.", "बाहेर पडताना Last Working Date भरा."],
            ["Full name", "Mobile number", "Designation", "Center", "Status", "Last Working Date"],
            "कर्मचारी अ‍ॅप उघडतो. पदनाम दुसरी लॉगिन भूमिका नाही.",
            "पगार वेगळी Admin किंवा Director क्रिया आहे.",
            ["प्रवेश फक्त Trainer, Mobilizer, Housekeeper आणि MIS भरू शकतात.", "Food & Hostel Supervisor ची अन्न आणि वसतिगृह पाने उपलब्ध नाहीत."],
            "कर्मचारी प्रशासन पान उघडत नाही.",
            ["पदनामाला वेगळी भूमिका समजणे."],
            ["लॉगिन अयशस्वी झाल्यास सक्रिय स्थिती आणि नंबर तपासा."],
            "काल्पनिक प्रशिक्षण कर्मचारी तयार करा.",
            ["प्रश्न: Counsellor प्रवेश भरते का? उत्तर: नाही."],
        ),
        kit.module(
            "मार्ग आणि थेट मागोवा",
            "Punch In नंतर फोन स्थान बिंदू पाठवू शकतो.",
            "कर्मचारी फोन वापरतो. पर्यवेक्षक Active Routes पाहतो.",
            "मोबाइल → Active Routes. इतिहास आणि playback पर्यवेक्षक पानावर.",
            "Punch In, GPS आणि Location परवानगी.",
            ["Punch In करा.", "Location परवानगी ठेवा.", "पर्यवेक्षक शेवटचे स्थान पाहतो.", "Punch Out नंतर Route History आणि playback वापरा."],
            ["Active route", "Last known location", "Playback speed"],
            "पाठवलेले बिंदूच दिसतात.",
            "मंजुरी नाही.",
            ["परवानगी किंवा नेटवर्क नसेल तर बिंदू येत नाही."],
            "फक्त नेमलेली सेंटर.",
            ["GPS बंद ठेवून थेट बिंदू अपेक्षित करणे."],
            ["जुना बिंदू असेल तर परवानगी आणि नेटवर्क तपासा."],
            "प्रशिक्षण फोनवर Punch In करून बिंदू तपासा.",
            ["प्रश्न: playback हरवलेले बिंदू तयार करते का? उत्तर: नाही."],
        ),
        kit.module(
            "रजा",
            "कर्मचारी रजा मागतो. पर्यवेक्षक मंजूर किंवा नामंजूर करतो.",
            "कर्मचारी सादर करतो. Center Manager आणि संबंधित पर्यवेक्षक ठरवतात.",
            "मोबाइल → Leave.",
            "सक्रिय कर्मचारी.",
            ["Leave उघडा.", "Casual, Sick, Paid, Unpaid किंवा Other निवडा.", "तारखा आणि कारण भरून सादर करा.", "मंजुरी किंवा नामंजुरी वाचा."],
            ["Leave type", "Dates", "Reason", "Status"],
            "मंजूर रजा उपस्थितीवर येते. पगारात Casual, Sick, Paid आणि Other सशुल्क आहेत. फक्त Unpaid अवैतनिक आहे.",
            "सादर, नंतर मंजुरी.",
            ["ही वैधानिक रजा शिल्लक नाही."],
            "कर्मचारी आपल्या विनंत्या पाहतो.",
            ["अवैतनिक दिवसाला Paid निवडणे."],
            ["Absent दिसत असेल तर त्या तारखेची मंजुरी तपासा."],
            "एक सशुल्क आणि एक विनापगारी विनंती तयार करा.",
            ["प्रश्न: आजारी रजेमुळे पगार कमी होतो का? उत्तर: या अर्जात नाही."],
        ),
        kit.module(
            "प्रवेश",
            "निवडक पदनाम प्रवेश सादर करतात. समीक्षक पुष्टी, नामंजुरी किंवा परत पाठवतो.",
            "Trainer, Mobilizer, Housekeeper आणि MIS सादर करतात.",
            "मोबाइल → Admissions.",
            "परवानगी असलेले पदनाम आणि सेंटर.",
            ["नवीन प्रवेश उघडा.", "फॉर्म भरा. मसुदा जतन करता येतो.", "Submit करा.", "समीक्षक पुष्टी, नामंजुरी किंवा परत पाठवतो."],
            ["Learner details", "Center", "Draft", "Submitted", "Confirmed", "Rejected", "Reverted"],
            "पुष्टी झालेला प्रवेश सेंटर आणि कर्मचाऱ्यासाठी गणला जातो.",
            "सादर, नंतर समीक्षा.",
            ["Counsellor, Receptionist, Q Team, Placement Officer, Warden, Watchman आणि Food & Hostel Supervisor प्रवेश सादर करत नाहीत."],
            "यादी नेमलेल्या सेंटरपुरती.",
            ["न परवानगी असलेल्या पदनामातून सादर करणे."],
            ["Submit नाकारले तर पदनाम तपासा."],
            "Mobilizer म्हणून एक प्रशिक्षण प्रवेश सादर करा.",
            ["प्रश्न: प्रत्येक कर्मचारी प्रवेश भरू शकतो का? उत्तर: नाही."],
        ),
        kit.module(
            "प्रवेश लक्ष्य",
            "पर्यवेक्षक मासिक लक्ष्य नेमतो.",
            "Director, Center Coordinator आणि Center Manager.",
            "Admissions → Targets.",
            "कर्मचारी आणि सेंटर.",
            ["Targets उघडा.", "महिना, सेंटर आणि कर्मचारी निवडा.", "मासिक लक्ष्य भरा.", "पुष्टी झालेल्या प्रवेशांशी तुलना करा."],
            ["Month", "Employee", "Target", "Achievement"],
            "लक्ष्य पर्यवेक्षकांना दिसते.",
            "ही नेमणूक आहे, प्रवेश मंजुरी नाही.",
            ["पानावर दिसणारा नियमच वापरा."],
            "कर्मचारी लक्ष्य नेमत नाही.",
            ["दुसऱ्या सेंटरला लक्ष्य देणे."],
            ["कर्मचारी दिसत नसेल तर सेंटर तपासा."],
            "लहान प्रशिक्षण लक्ष्य द्या.",
            ["प्रश्न: लक्ष्य प्रवेश पुष्ट करते का? उत्तर: नाही."],
        ),
        kit.module(
            "कामे",
            "पर्यवेक्षक काम नेमतो आणि नेमलेली व्यक्ती ते पूर्ण करते.",
            "Director आपल्या सेंटरच्या Center Manager ला नेमतो. Coordinator आपल्या सेंटरच्या Center Manager ला नेमतो. Center Manager आपल्या कर्मचाऱ्यांना नेमतो. Admin ही पाने वापरत नाही.",
            "मोबाइल → Tasks, My Tasks किंवा Assign Task.",
            "कर्मचारी त्या सेंटरचा असावा.",
            ["Assign Task उघडा.", "शीर्षक, वर्णन, कर्मचारी, देय तारीख आणि प्राधान्य भरा.", "कर्मचारी My Tasks मधून पूर्ण करतो.", "देय तारीख संपल्यावर overdue. आज देय असेल तर overdue नाही."],
            ["Title", "Description", "Assigned by", "Assigned employee", "Due date", "Priority", "Status"],
            "नेमलेल्या व्यक्तीला काम दिसते.",
            "पूर्ण झाल्यावर दुसरी मंजुरी नाही.",
            ["फक्त नेमलेली व्यक्ती पूर्ण करते."],
            "काम दुसऱ्या सेंटरमध्ये जात नाही.",
            ["दुसऱ्याचे काम पूर्ण करणे."],
            ["काम दिसत नसेल तर नेमणूक तपासा."],
            "एक काम नेमून कर्मचारी लॉगिनमधून पूर्ण करा.",
            ["प्रश्न: मॅनेजर कोणत्याही सेंटरला काम देतो का? उत्तर: नाही."],
        ),
        kit.module(
            "खर्च",
            "मागणी कर्मचारी → Center Manager → Center Coordinator → Director → Finance Team भरणा अशी जाते.",
            "कर्मचारी सादर करतो. तीन मंजुरी नंतर Finance Team भरणा नोंदवते.",
            "Expenses.",
            "सेंटर आणि प्रकार.",
            ["प्रकार, रक्कम आणि कागद भरून सादर करा.", "Center Manager, नंतर Coordinator, नंतर Director मंजूर करतात.", "Finance Team संदर्भ नोंदवते.", "वॉलेट खर्च पुन्हा भरू नका."],
            ["Category", "Amount", "Documents", "Status", "Payment reference"],
            "मागणी भरलेली किंवा नामंजूर होते.",
            "वर लिहिलेली साखळी.",
            ["मंजुरी वगळू नका."],
            "कर्मचारी आपल्या मागण्या पाहतो.",
            ["Director पूर्वी Finance कडे पाठवणे."],
            ["रांगेत नसेल तर सध्याची स्थिती वाचा."],
            "लहान प्रशिक्षण खर्च साखळीतून न्या. प्रत्यक्ष पैसे वापरू नका.",
            ["प्रश्न: Finance Team रक्कम मंजूर करते का? उत्तर: नाही, भरणा नोंदवते."],
        ),
        kit.module(
            "Center Wallet",
            "वॉलेटमध्ये सेंटरचे निधी असतात. उपलब्ध शिल्लक म्हणजे नोंदलेले पैसे. प्रलंबित खर्च अजून वजा झालेले नसतात.",
            "Admin निधी भरतो. Director, Coordinator आणि Center Manager पाहतात. Finance Team ची वॉलेट पाने नाहीत.",
            "वेब → Center Wallet. Add Funds फक्त Admin.",
            "सेंटर आणि Admin.",
            ["Admin Add Funds मध्ये सेंटर, रक्कम, तारीख, प्रकार आणि संदर्भ जतन करतो.", "Overview उपलब्ध शिल्लक दाखवते.", "प्रलंबित खर्च वेगळे दिसतात.", "Wallet Ledger नोंदलेले credit आणि debit दाखवते.", "लेजर डाउनलोड करा."],
            ["Available balance", "Pending expenses", "UTR", "Ledger"],
            "नोंदलेला credit शिल्लक वाढवतो. प्रलंबित खर्च नोंदलेली शिल्लक लगेच कमी करत नाही.",
            "पगार या वॉलेटमधून जात नाही.",
            ["Finance Team ला निधी भरणारे समजू नका."],
            "नेमलेली सेंटर. Admin सर्व.",
            ["प्रलंबित खर्च आधीच वजा झाला असे समजणे."],
            ["शिल्लक कमी वाटली तर लेजरमधील नोंदलेल्या ओळी तपासा."],
            "प्रशिक्षण सेंटरवर लेजर वाचा. प्रत्यक्ष निधी भरू नका.",
            ["प्रश्न: Add Funds कोण दाबतो? उत्तर: Admin."],
        ),
    ]


def role_blocks(role, lang):
    name = role["en"]
    if lang == "en":
        head = [
            ("h1", "Role and responsibilities"),
            ("p", role["duty_en"]),
            ("h2", "Where this role signs in"),
            ("p", role["where_en"]),
            ("h2", "This role can"),
            ("bullets", role["can_en"]),
            ("h2", "This role cannot"),
            ("bullets", role["cannot_en"]),
            ("h1", "Daily, weekly, and monthly work"),
            ("h2", "Daily"),
            ("bullets", role["daily_en"]),
            ("h2", "Weekly"),
            ("bullets", role["weekly_en"]),
            ("h2", "Monthly"),
            ("bullets", role["monthly_en"]),
            ("h1", "Access"),
            ("p", "Center limits follow the assignment. Admin is the organization-wide user. A Director sees directed centers, a Coordinator sees coordinated centers, a Center Manager sees managed centers, and Finance Team sees finance centers. An employee sees their own salary and not another employee's salary or bank account."),
            ("note", "Recommended routines in the SOP are office practice. Only the restrictions in this manual are application rules."),
        ]
        groups = [common_login("en"), attendance("en")]
        if role["ops"]:
            groups.extend(operations("en"))
        if role["payroll"] == "full":
            groups.append(payroll_manual("en"))
        elif role["payroll"] == "finance":
            groups.append(finance_manual("en"))
        elif role["payroll"] == "employee":
            groups.append(employee_pay("en", role))
        return head + [block for group in groups for block in group] + [
            ("h1", "Practical exercise"),
            ("p", role["exercise_en"]),
            ("h1", "Frequently asked questions"),
            ("bullets", role["faq_en"]),
        ]
    head = [
        ("h1", "भूमिका आणि जबाबदाऱ्या"),
        ("p", role["duty_mr"]),
        ("h2", "लॉगिन कुठे"),
        ("p", role["where_mr"]),
        ("h2", "ही भूमिका करू शकते"),
        ("bullets", role["can_mr"]),
        ("h2", "ही भूमिका करू शकत नाही"),
        ("bullets", role["cannot_mr"]),
        ("h1", "दैनंदिन, साप्ताहिक आणि मासिक काम"),
        ("h2", "दैनंदिन"),
        ("bullets", role["daily_mr"]),
        ("h2", "साप्ताहिक"),
        ("bullets", role["weekly_mr"]),
        ("h2", "मासिक"),
        ("bullets", role["monthly_mr"]),
        ("h1", "प्रवेश मर्यादा"),
        ("p", "Admin संपूर्ण संस्था पाहतो. Director, Coordinator, Center Manager आणि Finance Team फक्त नेमलेली सेंटर पाहतात. कर्मचारी दुसऱ्याचा पगार किंवा बँक खाते पाहत नाही."),
        ("note", "SOP मधील सवयी कार्यालयीन सराव आहेत. अर्ज फक्त येथे लिहिलेले निर्बंध लागू करतो."),
    ]
    groups = [common_login("mr"), attendance("mr")]
    if role["ops"]:
        groups.extend(operations("mr"))
    if role["payroll"] == "full":
        groups.append(payroll_manual("mr"))
    elif role["payroll"] == "finance":
        groups.append(finance_manual("mr"))
    elif role["payroll"] == "employee":
        groups.append(employee_pay("mr", role))
    return head + [block for group in groups for block in group] + [
        ("h1", "प्रात्यक्षिक"),
        ("p", role["exercise_mr"]),
        ("h1", "नेहमीचे प्रश्न"),
        ("bullets", role["faq_mr"]),
    ]


def employee_pay(lang, role):
    extra = role["extra_en"] if lang == "en" else role["extra_mr"]
    if lang == "en":
        return [
            ("h1", "My Salary"),
            ("p", "Open the mobile dashboard tile My Salary. You can see your own paid slips, download a slip, request an advance, and read your own advance status. You cannot see another employee's salary, bank account, or the center payroll."),
            ("steps", [
                "Open My Salary.",
                "Select a paid month and open the slip.",
                "Read earnings, attendance deduction, advance recovery, and net salary.",
                "To request an advance, open Request Advance, enter the amount and reason, and submit.",
                "Read the status in My Advance. You do not approve your own request.",
            ]),
            ("p", extra),
            ("note", "Casual, sick, paid, and other leave do not reduce salary in this application. Unpaid leave and absence do. A half day reduces half of one day's salary."),
        ]
    return [
        ("h1", "My Salary"),
        ("p", "मोबाइल डॅशबोर्डवरील My Salary उघडा. आपली स्लिप, स्लिप डाउनलोड, अ‍ॅडव्हान्स विनंती आणि आपली स्थिती येथे आहे. दुसऱ्याचा पगार, बँक खाते किंवा सेंटर पगार येत नाही."),
        ("steps", [
            "My Salary उघडा.",
            "भरलेला महिना निवडून स्लिप उघडा.",
            "कमाई, उपस्थिती कपात, अ‍ॅडव्हान्स वसुली आणि निव्वळ पगार वाचा.",
            "Request Advance मध्ये रक्कम आणि कारण भरून सादर करा.",
            "My Advance मध्ये स्थिती वाचा. स्वतःची विनंती मंजूर करू नका.",
        ]),
        ("p", extra),
        ("note", "या अर्जात Casual, Sick, Paid आणि Other रजेमुळे पगार कमी होत नाही. Unpaid रजा आणि गैरहजेरीमुळे कमी होतो. अर्धा दिवस म्हणजे अर्धा दिवस पगार."),
    ]


def roles():
    def emp(en, mr, extra_en, extra_mr, admissions=False):
        can = ["Punch In and Punch Out.", "View own attendance, route, tasks, leave, and expenses.", "View own salary slips and request a salary advance."]
        cannot = ["Open another employee's salary or bank details.", "Approve payroll, expenses, or attendance corrections.", "Add wallet funds or record payments."]
        if admissions:
            can.append("Submit admissions.")
        else:
            cannot.append("Submit admissions.")
        return {
            "en": en, "mr": mr, "ops": False, "payroll": "employee",
            "duty_en": f"{en} is an employee designation. The login role remains Employee. {extra_en}",
            "duty_mr": f"{mr} हे कर्मचारी पदनाम आहे. लॉगिन भूमिका Employee राहते. {extra_mr}",
            "where_en": "Mobile app. This designation does not use the web payroll or finance pages.",
            "where_mr": "मोबाइल अ‍ॅप. हे पदनाम वेब पगार किंवा वित्त पाने वापरत नाही.",
            "can_en": can, "cannot_en": cannot,
            "can_mr": ["Punch In आणि Punch Out.", "आपली उपस्थिती, मार्ग, कामे, रजा आणि खर्च.", "आपली पगार स्लिप आणि अ‍ॅडव्हान्स विनंती."],
            "cannot_mr": ["दुसऱ्याचा पगार किंवा बँक तपशील.", "पगार, खर्च किंवा दुरुस्ती मंजूर करणे.", "वॉलेट भरणे किंवा भरणा नोंदवणे."] + ([] if admissions else ["प्रवेश सादर करणे."]),
            "daily_en": ["Punch In on arrival and Punch Out on leaving.", "Complete tasks due today.", "Reply to a leave or expense question from the supervisor."],
            "daily_mr": ["येताना Punch In आणि जाताना Punch Out.", "आज देय कामे पूर्ण करा.", "पर्यवेक्षकाच्या प्रश्नाला उत्तर द्या."],
            "weekly_en": ["Read your attendance history.", "Submit any missing correction request through the supervisor.", "Check pending tasks."],
            "weekly_mr": ["उपस्थिती इतिहास वाचा.", "राहिलेली दुरुस्ती पर्यवेक्षकाकडे द्या.", "प्रलंबित कामे तपासा."],
            "monthly_en": ["Download your own paid salary slip.", "Read any advance recovery on that slip.", "Do not calculate another person's pay."],
            "monthly_mr": ["आपली भरलेली स्लिप डाउनलोड करा.", "त्यावरील अ‍ॅडव्हान्स वसुली वाचा.", "दुसऱ्याचा पगार काढू नका."],
            "extra_en": extra_en, "extra_mr": extra_mr,
            "exercise_en": "Log in, punch in and out, complete one task, and open My Salary. If this designation submits admissions, save one draft.",
            "exercise_mr": "लॉगिन करा, Punch In आणि Punch Out करा, एक काम पूर्ण करा आणि My Salary उघडा. प्रवेश परवानगी असेल तर एक मसुदा जतन करा.",
            "faq_en": ["Q: Is my designation a separate login? A: No. It is Employee.", "Q: Can I see the center salary sheet? A: No."],
            "faq_mr": ["प्रश्न: पदनाम वेगळे लॉगिन आहे का? उत्तर: नाही.", "प्रश्न: सेंटर पगार पत्रक दिसते का? उत्तर: नाही."],
        }
    return [
        {
            "en": "Admin", "mr": "अ‍ॅडमिन", "ops": True, "payroll": "full",
            "duty_en": "Admin maintains centers, users, and organization-wide setup. Admin can open every center. Admin sets payroll structure and employee salary with the Director. Admin adds wallet funds. Admin does not record salary or expense payments; Finance Team does.",
            "duty_mr": "Admin सेंटर, वापरकर्ते आणि संस्थेची मांडणी सांभाळतो. Admin सर्व सेंटर पाहतो. पगार रचना आणि कर्मचारी पगार Admin आणि Director ठेवतात. वॉलेट निधी Admin भरतो. पगार किंवा खर्चाचा भरणा Finance Team नोंदवते.",
            "where_en": "Web panel and mobile app.", "where_mr": "वेब पॅनल आणि मोबाइल अ‍ॅप.",
            "can_en": ["Create centers and users.", "Set Payroll Settings, Employee Salary, Bank Details, and holidays.", "Add Funds.", "Generate a draft payroll.", "See Salary Payments, but the server refuses Admin when Record payment is pressed."],
            "can_mr": ["सेंटर आणि वापरकर्ते तयार करणे.", "Payroll Settings, Employee Salary, Bank Details आणि सुट्ट्या.", "Add Funds.", "पगार मसुदा.", "Salary Payments पाहणे, पण Record payment सर्व्हर नाकारतो."],
            "cannot_en": ["Record salary, advance, settlement, or expense payments.", "Use task assignment pages.", "Treat Director as organization-wide."],
            "cannot_mr": ["पगार, अ‍ॅडव्हान्स, सेटलमेंट किंवा खर्च भरणा नोंदवणे.", "कामे नेमण्याची पाने.", "Director ला संपूर्ण संस्था समजणे."],
            "daily_en": ["Check new user and center requests.", "Watch failed logins reported by staff."],
            "daily_mr": ["नवीन वापरकर्ता आणि सेंटर विनंत्या.", "लॉगिन अडचणी."],
            "weekly_en": ["Review centers without a coordinator.", "Confirm wallet references."],
            "weekly_mr": ["Coordinator नसलेली सेंटर.", "वॉलेट संदर्भ."],
            "monthly_en": ["Confirm every active employee has a salary row before the manager generates payroll.", "Review the payroll audit list."],
            "monthly_mr": ["पगार तयार होण्यापूर्वी पगार ओळ तपासा.", "पगार ऑडिट यादी."],
            "exercise_en": "On the training system, create a center, a user, a simple salary setting, and a fictional bank row. Do not record a payment.",
            "exercise_mr": "प्रशिक्षण प्रणालीवर सेंटर, वापरकर्ता, साधी पगार सेटिंग आणि काल्पनिक बँक ओळ तयार करा. भरणा नोंदवू नका.",
            "faq_en": ["Q: Can Admin pay the salary? A: No. Finance Team records it.", "Q: Can Admin see all centers? A: Yes."],
            "faq_mr": ["प्रश्न: Admin पगार भरते का? उत्तर: नाही.", "प्रश्न: Admin सर्व सेंटर पाहते का? उत्तर: होय."],
        },
        {
            "en": "Director", "mr": "संचालक", "ops": True, "payroll": "full",
            "duty_en": "Director works inside directed centers. Director can set payroll, salary, bank details, and holidays for those centers, give final approval for attendance correction, salary, advance, and settlement, and approve expenses. Director cannot add wallet funds and cannot record finance payments.",
            "duty_mr": "Director नेमलेल्या सेंटरमध्ये काम करतो. त्या सेंटरसाठी पगार, बँक आणि सुट्ट्या ठेवतो आणि दुरुस्ती, पगार, अ‍ॅडव्हान्स, सेटलमेंट आणि खर्चाची अंतिम मंजुरी देतो. वॉलेट निधी भरत नाही आणि वित्त भरणा नोंदवत नाही.",
            "where_en": "Web panel and mobile app.", "where_mr": "वेब पॅनल आणि मोबाइल अ‍ॅप.",
            "can_en": ["Final approval of corrections, payroll, advances, and settlements.", "Assign tasks to Center Managers of directed centers.", "View Center Wallet without Add Funds."],
            "can_mr": ["दुरुस्ती, पगार, अ‍ॅडव्हान्स आणि सेटलमेंटची अंतिम मंजुरी.", "नेमलेल्या सेंटरच्या मॅनेजरला कामे.", "Add Funds शिवाय वॉलेट पाहणे."],
            "cannot_en": ["See a center that is not directed.", "Record a payment.", "Approve their own request.", "Skip a missing coordinator."],
            "cannot_mr": ["न नेमलेले सेंटर.", "भरणा नोंदवणे.", "स्वतःची विनंती मंजूर करणे.", "Coordinator शिवाय पुढे जाणे."],
            "daily_en": ["Review items waiting for Director.", "Assign only work that belongs to a directed center."],
            "daily_mr": ["Director कडे थांबलेल्या बाबी.", "फक्त नेमलेल्या सेंटरची कामे."],
            "weekly_en": ["Review expense and correction queues.", "Review target achievement."],
            "weekly_mr": ["खर्च आणि दुरुस्ती रांगा.", "लक्ष्य प्राप्ती."],
            "monthly_en": ["Give the final payroll approval only after the coordinator step.", "Read the locked sheet before approval."],
            "monthly_mr": ["Coordinator नंतरच अंतिम पगार मंजुरी.", "बंद पत्रक आधी वाचा."],
            "exercise_en": "Open Salary Approvals for a training draft and identify the status. Do not approve production payroll.",
            "exercise_mr": "प्रशिक्षण मसुद्याची स्थिती ओळखा. प्रत्यक्ष पगार मंजूर करू नका.",
            "faq_en": ["Q: Does Director see every center? A: No, only directed centers.", "Q: Can Director pay salary? A: No."],
            "faq_mr": ["प्रश्न: Director सर्व सेंटर पाहतो का? उत्तर: नाही.", "प्रश्न: पगार भरतो का? उत्तर: नाही."],
        },
        {
            "en": "Finance Team", "mr": "वित्त विभाग", "ops": False, "payroll": "finance",
            "duty_en": "Finance Team records payments after approval. It does not decide salary amounts and does not operate the Center Wallet.",
            "duty_mr": "Finance Team मंजुरीनंतर भरणा नोंदवते. पगाराची रक्कम ठरवत नाही आणि Center Wallet चालवत नाही.",
            "where_en": "Web panel only.", "where_mr": "फक्त वेब पॅनल.",
            "can_en": ["Record expense payments.", "Record one salary payment at a time.", "Record advance and settlement payments.", "Download Bank Excel."],
            "can_mr": ["खर्च भरणा.", "एका वेळी एक पगार भरणा.", "अ‍ॅडव्हान्स आणि सेटलमेंट भरणा.", "Bank Excel."],
            "cannot_en": ["Sign in on mobile.", "Add wallet funds.", "Approve a salary sheet.", "See a center that is not assigned."],
            "cannot_mr": ["मोबाइल लॉगिन.", "वॉलेट भरणे.", "पगार पत्रक मंजूर करणे.", "न नेमलेले सेंटर."],
            "daily_en": ["Clear the expense payment queue.", "Record only payments that have a real reference."],
            "daily_mr": ["खर्च भरणा रांग.", "खरा संदर्भ असलेलाच भरणा."],
            "weekly_en": ["Match payment references to the bank advice.", "Separate wallet expenses from unpaid claims."],
            "weekly_mr": ["संदर्भ बँक सल्ल्याशी जुळवा.", "वॉलेट खर्च वेगळे ठेवा."],
            "monthly_en": ["Pay approved salary lines.", "Download Bank Excel.", "Confirm advance recovery appears only after a line is fully paid."],
            "monthly_mr": ["मंजूर पगार ओळी.", "Bank Excel.", "वसुली पूर्ण भरल्यानंतरच."],
            "exercise_en": "On a training run, identify Record payment, Mode, Reference, and Date. Stop before saving if the run is production data.",
            "exercise_mr": "प्रशिक्षण ओळीवर Record payment, Mode, Reference आणि Date ओळखा. प्रत्यक्ष माहिती असेल तर जतन करू नका.",
            "faq_en": ["Q: Does Record payment send money? A: No. It stores the payment you already made or received instructions to record.", "Q: Can Finance add wallet funds? A: No."],
            "faq_mr": ["प्रश्न: Record payment पैसे पाठवते का? उत्तर: नाही.", "प्रश्न: वॉलेट भरता येतो का? उत्तर: नाही."],
        },
        {
            "en": "Center Coordinator", "mr": "सेंटर समन्वयक", "ops": True, "payroll": "full",
            "duty_en": "The Coordinator verifies the centers they coordinate: attendance corrections, salary sheets, advances, settlements, expenses, and tasks for Center Managers.",
            "duty_mr": "Coordinator नेमलेल्या सेंटरची दुरुस्ती, पगार पत्रक, अ‍ॅडव्हान्स, सेटलमेंट, खर्च आणि मॅनेजरची कामे तपासतो.",
            "where_en": "Web panel and mobile app.", "where_mr": "वेब पॅनल आणि मोबाइल अ‍ॅप.",
            "can_en": ["Verify corrections and salary before the Director.", "Approve the coordinator step of an advance or settlement.", "Start the Center Manager's own correction, advance review, or settlement.", "Assign tasks to Center Managers."],
            "can_mr": ["Director पूर्वी दुरुस्ती आणि पगार तपासणे.", "अ‍ॅडव्हान्स आणि सेटलमेंटची coordinator पायरी.", "मॅनेजरची स्वतःची दुरुस्ती किंवा सेटलमेंट सुरू करणे.", "मॅनेजरला कामे नेमणे."],
            "cannot_en": ["Change employee salary.", "Skip themselves when the center has no coordinator.", "Record finance payments.", "Add wallet funds."],
            "cannot_mr": ["कर्मचारी पगार बदलणे.", "Coordinator नसताना पायरी वगळणे.", "वित्त भरणा.", "वॉलेट भरणे."],
            "daily_en": ["Review the correction and expense queue.", "Watch unmarked attendance."],
            "daily_mr": ["दुरुस्ती आणि खर्च रांग.", "न नोंदलेली उपस्थिती."],
            "weekly_en": ["Review targets and tasks.", "Confirm each center still has a coordinator."],
            "weekly_mr": ["लक्ष्य आणि कामे.", "प्रत्येक सेंटरला coordinator आहे का."],
            "monthly_en": ["Verify the salary sheet before the Director.", "Return a sheet that still has a pending correction."],
            "monthly_mr": ["Director पूर्वी पत्रक तपासा.", "प्रलंबित दुरुस्ती असेल तर परत पाठवा."],
            "exercise_en": "Open a training correction and name the next role after coordinator approval.",
            "exercise_mr": "प्रशिक्षण दुरुस्ती उघडून coordinator मंजुरीनंतर पुढील भूमिका सांगा.",
            "faq_en": ["Q: Can the coordinator be skipped? A: No.", "Q: Can the coordinator edit salary? A: No."],
            "faq_mr": ["प्रश्न: coordinator वगळता येतो का? उत्तर: नाही.", "प्रश्न: पगार बदलतो का? उत्तर: नाही."],
        },
        {
            "en": "Center Manager", "mr": "सेंटर मॅनेजर", "ops": True, "payroll": "full",
            "duty_en": "The Center Manager runs daily work at the managed center: attendance, team viewing, tasks, expenses, admissions review, and draft payroll. The manager does not change salary configuration or original attendance.",
            "duty_mr": "Center Manager नेमलेल्या सेंटरचे दैनंदिन काम चालवतो: उपस्थिती, टीम, कामे, खर्च, प्रवेश समीक्षा आणि पगार मसुदा. पगार रचना किंवा मूळ उपस्थिती बदलत नाही.",
            "where_en": "Web panel and mobile app. The manager can punch.", "where_mr": "वेब पॅनल आणि मोबाइल अ‍ॅप. मॅनेजर पंच करू शकतो.",
            "can_en": ["Request attendance corrections for the team.", "Generate and submit monthly payroll.", "Approve the first step of a team advance.", "Start a team member's settlement.", "Approve the first step of an expense."],
            "can_mr": ["टीमसाठी उपस्थिती दुरुस्ती.", "मासिक पगार तयार करून सादर करणे.", "टीम अ‍ॅडव्हान्सची पहिली पायरी.", "टीम सेटलमेंट सुरू करणे.", "खर्चाची पहिली पायरी."],
            "cannot_en": ["Edit salary or original attendance.", "Approve their own correction, advance, or settlement.", "Give Director approval.", "Record a finance payment."],
            "cannot_mr": ["पगार किंवा मूळ उपस्थिती संपादित करणे.", "स्वतःची दुरुस्ती, अ‍ॅडव्हान्स किंवा सेटलमेंट मंजूर करणे.", "Director मंजुरी.", "वित्त भरणा."],
            "daily_en": ["Punch and review team attendance.", "Clear the expense and task queue.", "Watch admissions waiting for review."],
            "daily_mr": ["पंच आणि टीम उपस्थिती.", "खर्च आणि कामे.", "प्रवेश समीक्षा."],
            "weekly_en": ["Review routes and targets.", "Send correction requests before the weekend where possible."],
            "weekly_mr": ["मार्ग आणि लक्ष्य.", "दुरुस्ती विनंत्या लवकर पाठवा."],
            "monthly_en": ["Generate the draft only after corrections and salary rows are complete.", "Submit to the coordinator.", "Read payroll history."],
            "monthly_mr": ["दुरुस्ती आणि पगार ओळी पूर्ण झाल्यावर मसुदा.", "Coordinator कडे सादर करा.", "पगार इतिहास."],
            "exercise_en": "Open Generate Monthly Payroll, select the training center and a finished month, and stop before submission if the data is not a training record.",
            "exercise_mr": "Generate Monthly Payroll उघडा. प्रशिक्षण नसेल तर सादर करू नका.",
            "faq_en": ["Q: Can the manager change monthly salary on the draft? A: No.", "Q: Who starts the manager's own correction? A: The Coordinator."],
            "faq_mr": ["प्रश्न: मसुद्यावर मासिक पगार बदलतो का? उत्तर: नाही.", "प्रश्न: मॅनेजरची दुरुस्ती कोण सुरू करतो? उत्तर: Coordinator."],
        },
        emp("Mobilizer", "मोबिलायझर", "A Mobilizer can submit admissions and expenses.", "मोबिलायझर प्रवेश आणि खर्च सादर करू शकतो.", True),
        emp("Trainer", "प्रशिक्षक", "A Trainer can submit admissions.", "प्रशिक्षक प्रवेश सादर करू शकतो.", True),
        emp("MIS", "एमआयएस", "MIS can submit admissions and uses the same employee app for attendance and salary slips.", "एमआयएस प्रवेश सादर करू शकतो आणि उपस्थिती व पगार स्लिपसाठी तेच कर्मचारी अ‍ॅप वापरतो.", True),
        emp("Housekeeper", "हाउसकीपर", "A Housekeeper can submit admissions in this application.", "हाउसकीपर या अर्जात प्रवेश सादर करू शकतो.", True),
        emp("Counsellor", "समुपदेशक", "A Counsellor does not submit admissions. The application spelling is Counsellor.", "समुपदेशक प्रवेश सादर करत नाही. अर्जातील शब्द Counsellor आहे.", False),
        emp("Placement Officer", "प्लेसमेंट अधिकारी", "A Placement Officer uses attendance, tasks, leave, expenses, and own salary. Placement cases are not a separate module in the reviewed source.", "प्लेसमेंट अधिकारी उपस्थिती, कामे, रजा, खर्च आणि आपला पगार वापरतो. वेगळे प्लेसमेंट मॉड्यूल या आवृत्तीत नाही.", False),
        emp("Receptionist", "रिसेप्शनिस्ट", "A Receptionist does not submit admissions.", "रिसेप्शनिस्ट प्रवेश सादर करत नाही.", False),
        emp("Q Team", "गुणवत्ता विभाग", "Q Team is the quality designation. It does not submit admissions and has no separate quality-audit screen in the reviewed source.", "Q Team गुणवत्ता पदनाम आहे. ते प्रवेश सादर करत नाही आणि वेगळी गुणवत्ता पाने या आवृत्तीत नाहीत.", False),
        emp("Warden", "वॉर्डन", "A Warden uses the employee app. Hostel occupancy is not an available screen.", "वॉर्डन कर्मचारी अ‍ॅप वापरतो. वसतिगृह भरण्याचे पान उपलब्ध नाही.", False),
        emp("Watchman", "पहारेकरी", "A Watchman uses attendance, routes, tasks, leave, expenses, and own salary slips.", "पहारेकरी उपस्थिती, मार्ग, कामे, रजा, खर्च आणि आपली पगार स्लिप वापरतो.", False),
        emp("Food & Hostel Supervisor", "अन्न आणि वसतिगृह पर्यवेक्षक", "Food expenses, hostel expenses, daily food consumption, and hostel occupancy are reserved labels. They do not have screens in this version. Use attendance, tasks, leave, expenses, and My Salary.", "अन्न खर्च, वसतिगृह खर्च, दैनंदिन अन्न आणि वसतिगृह भरणे ही नावे राखीव आहेत. या आवृत्तीत ती पाने नाहीत. उपस्थिती, कामे, रजा, खर्च आणि My Salary वापरा.", False),
    ]


def complete_manual(lang):
    intro = [
        ("h1", "How to use this manual" if lang == "en" else "हे पुस्तक कसे वापरावे"),
        ("p", "Use the role manual for daily work. Use this complete manual to see how the modules connect. English names of screens, buttons, and fields are the names shown in the application." if lang == "en" else "दैनंदिन कामासाठी भूमिका पुस्तक वापरा. मॉड्यूल कसे जोडले आहेत हे पाहण्यासाठी हे संपूर्ण पुस्तक वापरा. पाने, बटणे आणि रकाने यांची इंग्रजी नावे अर्जात दिसतात तशीच ठेवली आहेत."),
        ("h1", "Application map" if lang == "en" else "अर्जाचा नकाशा"),
        ("p", "SkillNexus ERP is the training name. The installed screens may still show the previous product name. Centers contain employees. Employees punch attendance and may submit leave, tasks, expenses, and, for four designations, admissions. Supervisors approve. Admin adds wallet funds. Finance Team records approved expense payments and approved salary, advance, and settlement payments. Payroll never changes the wallet." if lang == "en" else "प्रशिक्षण नाव SkillNexus ERP आहे. बसवलेल्या स्क्रीनवर जुने नाव दिसू शकते. सेंटरमध्ये कर्मचारी असतात. कर्मचारी उपस्थिती, रजा, कामे, खर्च आणि चार पदनामांसाठी प्रवेश भरतात. पर्यवेक्षक मंजूर करतात. Admin वॉलेट भरतो. Finance Team मंजूर खर्च, पगार, अ‍ॅडव्हान्स आणि सेटलमेंट नोंदवते. पगार वॉलेट बदलत नाही."),
        ("note", LIMITS),
        ("h1", "Notifications" if lang == "en" else "सूचना"),
        ("p", "The application sends notifications for attendance, tasks, admissions, expenses, approvals, payments, leave, attendance correction, payroll approval, salary payment, salary slip availability, salary advance, and settlement where those events exist. Open the notification and go to the named screen. Salary notifications do not include the salary amount or the bank account number. A notification is a prompt, not the approval itself." if lang == "en" else "उपस्थिती, कामे, प्रवेश, खर्च, मंजुरी, भरणा, रजा, दुरुस्ती, पगार मंजुरी, पगार भरणा, स्लिप, अ‍ॅडव्हान्स आणि सेटलमेंट या घटनांवर सूचना येतात. सूचना उघडून सांगितलेले पान उघडा. पगार सूचनेत रक्कम किंवा खाते क्रमांक नसतो. सूचना म्हणजे मंजुरी नाही."),
        ("h1", "Reports that exist" if lang == "en" else "उपलब्ध अहवाल"),
        ("bullets", [
            "Attendance history and attendance monitoring screens.",
            "Admission lists and target achievement.",
            "Task lists, including overdue after the due date.",
            "Expense lists and Payment Reports for Finance Team.",
            "Center Wallet ledger download for Admin, Director, Coordinator, and Center Manager.",
            "Payroll Dashboard totals, salary sheet PDF, salary sheet Excel, Finance Team Bank Excel, employee slip PDF, and the Payroll Reports audit list.",
        ] if lang == "en" else [
            "उपस्थिती इतिहास.",
            "प्रवेश यादी आणि लक्ष्य.",
            "कामांची यादी.",
            "खर्च यादी आणि Finance Team साठी Payment Reports.",
            "Center Wallet लेजर.",
            "Payroll Dashboard, पगार पत्रक PDF, पगार पत्रक Excel, Bank Excel, कर्मचारी स्लिप आणि Payroll Reports मधील ऑडिट यादी.",
        ]),
        ("h1", "Project Head" if lang == "en" else "Project Head"),
        ("p", "Project Head remains an old login value. It is not offered in the role picker, it cannot use the mobile app, and it has no current module. Do not train a Project Head operating procedure." if lang == "en" else "Project Head जुने लॉगिन मूल्य आहे. भूमिका यादीत नाही, मोबाइल अ‍ॅप वापरत नाही आणि सध्या मॉड्यूल नाही. त्यासाठी कार्यपद्धती शिकवू नका."),
    ]
    body = [common_login(lang), attendance(lang), *operations(lang)]
    flat = intro + [item for group in body for item in group] + payroll_manual(lang) + finance_manual(lang)
    return flat


def sop(lang):
    if lang == "en":
        return [
            ("h1", "How to read this SOP"),
            ("p", "A line marked Application rule is enforced by the software. A line marked Office practice is the recommended routine and is not a software lock."),
            ("h1", "Role routines"),
            ("table", [
                ["Role", "Daily", "Weekly", "Monthly"],
                ["Admin", "Users and centers", "Coordinator gaps and wallet references", "Salary rows and audit list"],
                ["Director", "Final approval queue", "Expenses, corrections, targets", "Final payroll approval"],
                ["Finance Team", "Approved expense payments", "Match references", "Salary, advance, settlement payments and Bank Excel"],
                ["Coordinator", "Correction and expense queue", "Tasks and targets", "Verify salary sheet"],
                ["Center Manager", "Attendance, tasks, expenses", "Routes and corrections", "Draft payroll"],
                ["Employee", "Punch and own tasks", "Own history", "Own slip and own advance"],
            ]),
            ("h1", "Monthly payroll processing"),
            ("steps", [
                "Office practice: Admin or Director reviews employee salary rows.",
                "Office practice: Admin, Director, or Finance Team reviews bank details before export.",
                "Application rule: the month uses actual calendar days and the attendance rules in the payroll manual.",
                "Application rule: pending attendance corrections block final submission.",
                "Office practice: review approved leave and holidays before generating.",
                "Office practice: read outstanding advances. Application rule: recovery cannot exceed outstanding or create negative net.",
                "Application rule: Center Manager or Admin generates the draft.",
                "Office practice: review the sheet. Application rule: monthly salary is not editable there.",
                "Application rule: submit to the Coordinator. A missing coordinator stops the flow.",
                "Application rule: Director final approval locks the snapshot.",
                "Application rule: Finance Team downloads Bank Excel. It does not send a bank transfer.",
                "Application rule: Finance Team records each salary payment with mode, reference, and date.",
                "Office practice: compare paid and unpaid lines on the run.",
                "Application rule: advance recovery posts when the salary line is fully paid.",
                "Application rule: the employee can open the slip after payment.",
                "Office practice: reconcile references to the bank advice. This reconciliation screen is not a separate payroll report.",
                "Application rule: use Payroll Dashboard, the sheet, and the audit list. Do not expect separate statutory report pages.",
            ]),
        ]
    return [
        ("h1", "ही कार्यपद्धती कशी वाचावी"),
        ("p", "Application rule म्हणजे अर्ज तो नियम लागू करतो. Office practice म्हणजे शिफारस केलेली सवय. ती सवय अर्जाचे कुलूप नाही."),
        ("h1", "भूमिका दिनक्रम"),
        ("table", [
            ["भूमिका", "दैनंदिन", "साप्ताहिक", "मासिक"],
            ["Admin", "वापरकर्ता आणि सेंटर", "Coordinator आणि वॉलेट", "पगार ओळी आणि ऑडिट"],
            ["Director", "अंतिम रांग", "खर्च, दुरुस्ती, लक्ष्य", "अंतिम पगार मंजुरी"],
            ["Finance Team", "मंजूर खर्च", "संदर्भ जुळवणे", "पगार, अ‍ॅडव्हान्स, सेटलमेंट आणि Bank Excel"],
            ["Coordinator", "दुरुस्ती आणि खर्च", "कामे आणि लक्ष्य", "पगार पत्रक तपासणी"],
            ["Center Manager", "उपस्थिती, कामे, खर्च", "मार्ग आणि दुरुस्ती", "पगार मसुदा"],
            ["कर्मचारी", "पंच आणि कामे", "आपला इतिहास", "आपली स्लिप आणि अ‍ॅडव्हान्स"],
        ]),
        ("h1", "मासिक पगार प्रक्रिया"),
        ("steps", [
            "Office practice: पगार ओळी तपासा.",
            "Office practice: बँक तपशील तपासा.",
            "Application rule: प्रत्यक्ष कॅलेंडर दिवस आणि उपस्थिती नियम.",
            "Application rule: प्रलंबित दुरुस्ती अंतिम सादरीकरण थांबवते.",
            "Office practice: रजा आणि सुट्ट्या आधी वाचा.",
            "Application rule: वसुली थकबाकीपेक्षा जास्त होत नाही आणि निव्वळ पगार शून्याखाली जात नाही.",
            "Application rule: Center Manager किंवा Admin मसुदा तयार करतो.",
            "Application rule: मासिक पगार त्या पानावर बदलता येत नाही.",
            "Application rule: Coordinator कडे सादर होते. Coordinator नसेल तर थांबते.",
            "Application rule: Director ची अंतिम मंजुरी स्नॅपशॉट बंद करते.",
            "Application rule: Finance Team Bank Excel उतरवते. पैसे जात नाहीत.",
            "Application rule: प्रत्येक पगार भरणा Mode, Reference आणि Date सह.",
            "Office practice: भरलेल्या आणि न भरलेल्या ओळी तुलना करा.",
            "Application rule: वसुली पगार पूर्ण भरल्यावर नोंदते.",
            "Application rule: भरण्यानंतर कर्मचारी स्लिप उघडतो.",
            "Office practice: संदर्भ बँक सल्ल्याशी जुळवा. वेगळे जुळवणी पान नाही.",
            "Application rule: Dashboard, पत्रक आणि ऑडिट यादी वापरा.",
        ]),
    ]


def exercises(lang):
    rows = [
        ["Login and change password", "Any training user", "Sign in, change password, sign out, sign in again."],
        ["Create a center and assign staff", "Admin", "Create a training center, assign a coordinator and a manager."],
        ["Create an employee", "Admin or Director", "Use a fictional name and a training mobile number."],
        ["Punch In and Punch Out", "Employee or Center Manager", "Read the status from the duration rule."],
        ["Active route", "Employee and supervisor", "Confirm a real point. Do not draw one."],
        ["Admission", "Mobilizer, Trainer, Housekeeper, or MIS", "Save a draft and submit one training admission."],
        ["Target and task", "Coordinator or Manager", "Assign one target and one task. Complete the task as the employee."],
        ["Expense", "Employee through Finance", "Walk a training claim through every status. Do not use production money."],
        ["Wallet", "Admin", "Read overview and ledger. Add funds only on a training center."],
        ["Simple and professional salary", "Admin or Director", "Save a training structure. Do not change a live salary."],
        ["Attendance correction", "Manager, Coordinator, Director", "Submit, verify, and give final approval on a training day."],
        ["Monthly payroll", "Center Manager, Coordinator, Director", "Generate, verify, and approve a training month."],
        ["Salary payment", "Finance Team", "Record one training payment with a fictional reference. Do not use bulk payment as a web button."],
        ["Bank Excel and slip", "Finance Team and employee", "Download the generic Bank Excel and the employee slip."],
        ["Advance", "Employee through Finance", "Request, approve, and record a training advance. Check recovery after the salary is fully paid."],
        ["Settlement", "Manager through Finance", "Start a training settlement. Leave gratuity, leave encashment, and notice at zero unless a trainer supplies an authorized amount."],
    ]
    if lang == "mr":
        title = "प्रात्यक्षिक"
        lead = "प्रत्यक्ष उत्पादन भरणा, उत्पादन पगार किंवा उत्पादन निधी वापरू नका."
        header = ["कृती", "भूमिका", "पूर्णत्वाची खूण"]
    else:
        title = "Practical exercises"
        lead = "Do not use production payments, production salaries, or production wallet funds."
        header = ["Exercise", "Role", "Done when"]
    return [("h1", title), ("note", lead), ("table", [header, *rows]), ("h1", "Checklist"), ("bullets", [r[0] for r in rows])]


def assessment(name, questions, lang):
    blocks = [("h1", name), ("p", "Answer from the reviewed application, not from a wished-for process." if lang == "en" else "तपासलेल्या अर्जानुसार उत्तर द्या.")]
    for i, (q, options, answer, why) in enumerate(questions, 1):
        blocks.append(("h2", f"{i}. {q}"))
        blocks.append(("bullets", options))
    blocks.append(("h1", "Answer key" if lang == "en" else "उत्तरे"))
    for i, (q, options, answer, why) in enumerate(questions, 1):
        blocks.append(("p", f"{i}. {answer} — {why}"))
    return blocks


def questions(kind):
    bank = {
        "admin": [
            ("Who can press Add Funds?", ["A. Finance Team", "B. Admin", "C. Center Manager", "D. Employee"], "B", "Add Funds allows only Admin."),
            ("Who records a salary payment?", ["A. Admin", "B. Director", "C. Finance Team", "D. Coordinator"], "C", "The server says only the finance team can record salary payments."),
            ("A 31-day month with no unpaid day pays:", ["A. Salary divided by 30", "B. The full monthly salary", "C. Salary minus Sundays", "D. Zero"], "B", "Full eligible attendance returns the full monthly salary."),
            ("Can Admin assign tasks from the task pages?", ["A. Yes", "B. No"], "B", "Admin has no task assignment pages."),
            ("Deleting an employee with payroll history is:", ["A. The normal exit", "B. Not allowed; mark inactive and set Last Working Date"], "B", "History is retained."),
        ],
        "director": [
            ("Director center access is:", ["A. Every center", "B. Directed centers", "C. No centers", "D. Finance centers only"], "B", "Director is not organization-wide."),
            ("The final payroll approval is given by:", ["A. Finance Team", "B. Center Manager", "C. Director", "D. Employee"], "C", "Director gives final approval after the coordinator."),
            ("A missing coordinator:", ["A. Is skipped", "B. Stops the correction or payroll step", "C. Lets the manager approve", "D. Pays the salary"], "B", "The application does not skip a missing coordinator."),
            ("Director can add wallet funds.", ["A. True", "B. False"], "B", "Add Funds is Admin only."),
            ("Director can approve their own request.", ["A. True", "B. False"], "B", "Self-approval is forbidden."),
        ],
        "finance": [
            ("Finance Team signs in on:", ["A. Mobile app", "B. Web panel only", "C. Both", "D. Neither"], "B", "Finance is excluded from the mobile session."),
            ("Record payment means:", ["A. The app sends a bank transfer", "B. Finance stores mode, reference, and date", "C. The wallet is debited", "D. The salary is approved"], "B", "Payment recording is not a transfer and does not change the wallet."),
            ("Bulk payment on the current web page:", ["A. Has a Select all button", "B. Is not a web screen; pay one line at a time", "C. Is available to employees", "D. Debits the wallet"], "B", "The web page records one line. The service bulk method has no dedicated screen."),
            ("Bank Excel is:", ["A. A payment sent to the bank", "B. A generic download for Finance Team", "C. Available to every employee", "D. A wallet ledger"], "B", "It lists fictional or stored payment details and does not move money."),
            ("Finance Team can open Center Wallet.", ["A. True", "B. False"], "B", "Wallet pages exclude Finance Team."),
        ],
        "coordinator": [
            ("The coordinator step can be skipped when the center has no coordinator.", ["A. True", "B. False"], "B", "A missing coordinator is an error."),
            ("The coordinator can edit employee salary.", ["A. True", "B. False"], "B", "Salary configuration is Admin and Director."),
            ("After coordinator approval, payroll goes to:", ["A. Finance payment immediately", "B. Director", "C. The employee", "D. The wallet"], "B", "Status becomes pending director."),
            ("Who starts the Center Manager's own correction?", ["A. The manager", "B. The coordinator", "C. Finance", "D. The employee"], "B", "The manager cannot start their own correction."),
            ("The coordinator sees every center.", ["A. True", "B. False"], "B", "Access is limited to coordinated centers."),
        ],
        "manager": [
            ("Center Manager can edit the configured monthly salary on the draft.", ["A. True", "B. False"], "B", "The configured salary is read-only there."),
            ("Original attendance is changed by typing a new punch on the attendance row.", ["A. True", "B. False"], "B", "The manager submits Attendance Correction. The original punch remains."),
            ("Mobile Generate uses:", ["A. Any future month", "B. The previous month through Calculate last month draft", "C. The wallet", "D. A bank transfer"], "B", "The mobile button calculates the previous month."),
            ("The first advance approval for a team member is:", ["A. Finance", "B. Center Manager", "C. Employee", "D. Admin"], "B", "Then coordinator, director, and finance payment."),
            ("Present starts at:", ["A. 4 hours", "B. 6 hours", "C. 8 hours", "D. Any punch"], "C", "480 minutes."),
        ],
        "employee": [
            ("An employee can open a colleague's salary slip.", ["A. True", "B. False"], "B", "Slips are limited to the signed-in employee."),
            ("Which designations submit admissions?", ["A. Every employee", "B. Trainer, Mobilizer, Housekeeper, and MIS", "C. Counsellor and Warden", "D. Finance Team"], "B", "The server allows those four."),
            ("Half Day starts at:", ["A. 2 hours", "B. 4 hours and remains Half Day until 8 hours", "C. 8 hours", "D. A missing punch"], "B", "240 to 479 minutes."),
            ("Unpaid leave in payroll is:", ["A. Paid", "B. Unpaid", "C. Ignored", "D. A wallet debit"], "B", "Only the unpaid type is unpaid. Casual, sick, paid, and other are paid in this payroll."),
            ("My Salary shows the center bank file.", ["A. True", "B. False"], "B", "Bank Excel is Finance Team on the web."),
        ],
        "payroll": [
            ("February with no unpaid eligible day pays:", ["A. Less because it has 28 days", "B. The full monthly salary", "C. Zero", "D. 30 days of pay"], "B", "Full half-units return the exact monthly salary."),
            ("One absent day in a 31-day month at ₹31,000.00 deducts:", ["A. ₹1,000.00", "B. ₹1,033.33", "C. ₹0.00", "D. ₹31,000.00"], "A", "31,000 divided by 31 is 1,000."),
            ("Employer statutory amount entered by Admin:", ["A. Reduces net pay", "B. Does not reduce net pay", "C. Debits the wallet", "D. Is a legal rate stored in the app"], "B", "Employee deductions reduce net. Employer amounts do not. No legal rate is stored."),
            ("Recovery is written to the advance ledger when:", ["A. The advance is requested", "B. The salary line is fully paid", "C. The draft is generated", "D. The wallet is credited"], "B", "Proposed recovery is not a posted recovery."),
            ("Approved payroll can be edited in place.", ["A. True", "B. False"], "B", "It is locked as a snapshot. There is no reopen form on the web page."),
            ("Salary payment changes the Center Wallet.", ["A. True", "B. False"], "B", "Payroll payments do not debit the wallet."),
            ("A Center Manager's own advance starts with:", ["A. Self approval", "B. The coordinator", "C. Finance", "D. Admin"], "B", "The manager step is skipped only for the manager's own request."),
            ("Gratuity is calculated automatically.", ["A. True", "B. False"], "B", "It stays zero until an authorized amount is entered."),
            ("The mobile correction button:", ["A. Lets you choose any date and time", "B. Submits yesterday as Present from 09:00 to 18:00", "C. Edits the original punch", "D. Pays salary"], "B", "Use the web form for a chosen date and time."),
            ("Pending corrections allow final payroll submission.", ["A. True", "B. False"], "B", "They block final submission."),
        ],
    }
    return bank[kind]


def quick(name, lines, lang):
    title = name if lang == "en" else name
    return [("h1", title), ("bullets", lines), ("note", "Application names stay in English." if lang == "en" else "अर्जातील नावे इंग्रजीतच ठेवा.")]


def matrix_rows():
    return [
        ["Action", "Admin", "Director", "Coordinator", "Center Manager", "Finance", "Employee"],
        ["All centers", "Yes", "No", "No", "No", "No", "No"],
        ["Assigned centers only", "No", "Yes", "Yes", "Yes", "Yes", "Own work"],
        ["Mobile app", "Yes", "Yes", "Yes", "Yes", "No", "Yes"],
        ["Punch", "No", "No", "No", "Yes", "No", "Yes"],
        ["Add Funds", "Yes", "No", "No", "No", "No", "No"],
        ["View wallet", "Yes", "Yes", "Yes", "Yes", "No", "No"],
        ["Submit admission", "No", "No", "No", "Review", "No", "Four designations"],
        ["Assign task", "No", "To managers", "To managers", "To employees", "No", "Completes own"],
        ["Expense approve", "No", "Final", "Second", "First", "Pays", "Submits"],
        ["Salary configuration", "Yes", "Yes", "No", "No", "No", "No"],
        ["Generate payroll", "Yes", "No", "No", "Yes", "No", "No"],
        ["Approve payroll", "Can open", "Final", "Verify", "Submits", "No", "No"],
        ["Record salary payment", "No", "No", "No", "No", "Yes", "No"],
        ["Own slip", "No", "No", "No", "Own if employee flow", "No", "Yes"],
    ]


def diagrams():
    items = [
        ("01_role_hierarchy", "Role hierarchy", [("Admin", "Organization-wide setup, users, centers, Add Funds"), ("Director", "Directed centers and final approval"), ("Center Coordinator", "Verifies the coordinated center"), ("Center Manager", "Daily center work and draft payroll"), ("Employee", "Punches, tasks, own slips"), ("Finance Team", "Web-only payment recording")]),
        ("02_center_assignment", "Center creation and assignment", [("Admin", "Creates the center"), ("Admin", "Assigns Coordinator and Manager"), ("Assigned roles", "See only that center"), ("Unassigned user", "Does not see the center")]),
        ("03_employee_login", "Employee creation and login", [("Admin or Director", "Creates the person, designation, and center"), ("Office", "Gives the first password"), ("Employee", "Signs in on mobile"), ("Admin", "Marks inactive instead of deleting history")]),
        ("04_attendance", "Attendance", [("Employee or Center Manager", "Punch In"), ("Application", "Status Punched In until Punch Out"), ("Employee or Center Manager", "Punch Out"), ("Application", "8 hours Present, 4 to under 8 Half Day, under 4 Absent")]),
        ("05_routes", "Routes and live tracking", [("Employee", "Punch In with location permission"), ("Phone", "Sends points"), ("Supervisor", "Reads Active Routes and last location"), ("Supervisor", "Plays stored history after Punch Out")]),
        ("06_admissions", "Admission submission and confirmation", [("Trainer, Mobilizer, Housekeeper, or MIS", "Saves and submits"), ("Reviewer", "Confirms, rejects, or reverts"), ("Other designations", "Cannot submit")]),
        ("07_targets", "Admission targets", [("Director, Coordinator, or Manager", "Assigns the monthly target"), ("Application", "Shows achievement against admissions"), ("Employee", "Does not assign targets")]),
        ("08_tasks", "Task assignment and completion", [("Director or Coordinator", "Assigns a Center Manager"), ("Center Manager", "Assigns an employee"), ("Employee", "Completes My Tasks"), ("Application", "Due today is not overdue")]),
        ("09_leave", "Leave", [("Employee", "Submits Casual, Sick, Paid, Unpaid, or Other"), ("Approver", "Approves or rejects"), ("Payroll", "Only Unpaid reduces pay")]),
        ("10_expense_approval", "Expense approval", [("Employee", "Submits"), ("Center Manager", "First decision"), ("Coordinator", "Second decision"), ("Director", "Final approval or rejection")]),
        ("11_expense_payment", "Expense payment", [("Director", "Approved claim"), ("Finance Team", "Records payment on the web"), ("Wallet expense", "Already settled; do not pay again")]),
        ("12_finance_responsibilities", "Finance Team responsibilities", [("Finance Team", "Web login"), ("Finance Team", "Pays approved expenses"), ("Finance Team", "Records salary, advance, and settlement"), ("Finance Team", "Does not add wallet funds or approve salary")]),
        ("13_wallet_allocation", "Wallet fund allocation", [("Admin", "Opens Add Funds"), ("Admin", "Enters amount, mode, and reference"), ("Center Wallet", "Posted balance increases"), ("Finance Team", "Has no Add Funds page")]),
        ("14_wallet_credit_debit", "Wallet credit and debit", [("Admin credit", "Increases posted balance"), ("Approved wallet expense", "Debits posted balance"), ("Pending expense", "Does not reduce posted balance yet"), ("Salary", "Never debits the wallet")]),
        ("15_wallet_ledger", "Wallet ledger", [("Admin, Director, Coordinator, or Manager", "Opens Wallet Ledger"), ("User", "Filters posted rows"), ("User", "Downloads the ledger"), ("Finance Team", "Does not open this page")]),
        ("16_wallet_reversal", "Wallet reversal", [("Authorized user", "Identifies a posted wallet entry"), ("Authorized user", "Records the reversing entry"), ("Ledger", "Shows both the original and the reversal"), ("Salary payment", "Is not reversed here")]),
        ("17_payroll_configuration", "Center payroll configuration", [("Admin or Director", "Opens Payroll Settings"), ("Admin or Director", "Chooses Simple or Professional"), ("Admin or Director", "Sets effective month and weekly off"), ("Center", "Can differ from another center")]),
        ("18_salary_configuration", "Employee salary configuration", [("Admin or Director", "Opens Salary Details"), ("Admin or Director", "Saves amount, date, and reason"), ("History", "Old row remains"), ("Center Manager", "Cannot edit it")]),
        ("19_salary_calculation", "Attendance-based salary calculation", [("Calendar", "Uses 28, 29, 30, or 31 actual days"), ("Payable day", "Counts as a full day"), ("Half day", "Counts as half"), ("Full eligible month", "Pays the full monthly salary")]),
        ("20_correction_approval", "Attendance correction approval", [("Center Manager", "Submits; original punch stays"), ("Coordinator", "Verifies. Missing coordinator stops the flow"), ("Director", "Final approval"), ("Locked payroll", "Is not changed by a later correction")]),
        ("21_payroll_generation", "Monthly payroll generation", [("Center Manager or Admin", "Generates the draft"), ("Application", "Blocks submission when salary or corrections are missing"), ("Center Manager", "Submits"), ("Status", "pending coordinator")]),
        ("22_salary_approval", "Salary sheet approval", [("Coordinator", "Verifies"), ("Director", "Final approval"), ("Status", "approved pending payment"), ("Snapshot", "Locked")]),
        ("23_individual_payment", "Individual salary payment", [("Finance Team", "Opens Salary Payments"), ("Finance Team", "Enters mode, reference, and date"), ("Finance Team", "Presses Record payment for one line"), ("Wallet", "Unchanged")]),
        ("24_bulk_payment", "Bulk salary payment limit", [("Service", "Can record a batch"), ("Current web page", "Has no Select all payment button"), ("Trainer", "Teach one Record payment at a time"), ("Duplicate reference", "Does not pay the same line twice")]),
        ("25_salary_slip", "Salary slip", [("Finance Team", "Fully pays the line"), ("Application", "Makes the slip available"), ("Employee", "Opens My Salary"), ("Employee", "Cannot open another person's slip")]),
        ("26_advance_approval", "Salary advance approval", [("Employee", "Submits amount and reason"), ("Center Manager", "First approval, except their own request"), ("Coordinator", "Second approval"), ("Director", "Final approval")]),
        ("27_advance_payment", "Salary advance payment", [("Finance Team", "Records the advance reference"), ("Ledger", "Shows the payment"), ("Payroll", "Recovers only the outstanding amount"), ("Wallet", "Unchanged")]),
        ("28_advance_recovery", "Automatic advance recovery", [("Draft payroll", "Proposes the installment"), ("Net pay", "Never goes below zero"), ("Full salary payment", "Posts the recovery"), ("Partial salary payment", "Does not post the recovery yet")]),
        ("29_advance_ledger", "Advance ledger", [("Finance or supervisor", "Opens Advance Ledger"), ("Ledger", "Shows payment and posted recovery"), ("Download", "PDF or Excel where the screen provides it"), ("Employee", "Sees own advance only")]),
        ("30_settlement", "Full and final settlement", [("Center Manager", "Starts a team settlement"), ("Coordinator", "Verifies, and starts the manager's own settlement"), ("Director", "Approves"), ("Finance Team", "Records payment. Gratuity stays zero until entered")]),
    ]
    for stem, title, nodes in items:
        diagram_path = HERE / "07_Workflow_Diagrams" / f"{stem}.png"
        kit.diagram(diagram_path, title, nodes)


def samples():
    folder = HERE / "14_Sample_Reports"
    employer = "Demonstration Employer"
    kit.workbook(folder / "SkillNexus ERP Sample Workbooks.xlsx", [
        ("Bank payment", [
            ["Employee code", "Employee name", "Account holder", "Bank name", "Account number", "IFSC", "Net amount", "Payment reference", "Employer", "Software"],
            ["TR-001", "Asha Kulkarni", "Asha Kulkarni", "Training National Bank", "000000001234", "TRNG0000001", EX["one_absent_earned"], "NEFT-TRAIN-001", employer, "SkillNexus ERP"],
            ["TR-002", "Ravi Patil", "Ravi Patil", "Training National Bank", "000000005678", "TRNG0000001", EX["half_earned"], "NEFT-TRAIN-002", employer, "SkillNexus ERP"],
        ]),
        ("Simple salary sheet", [
            ["Employee", "Gross", "Payable days", "Attendance deduction", "Advance recovery", "Net", "Status"],
            ["Asha Kulkarni", EX["gross"], "30 of 31", EX["one_absent_ded"], "₹0.00", EX["one_absent_earned"], "approved pending payment"],
            ["Total", EX["gross"], "", EX["one_absent_ded"], "₹0.00", EX["one_absent_earned"], "Demonstration"],
        ]),
        ("Professional salary sheet", [
            ["Employee", "Basic", "HRA", "Special allowance", "Gross", "Employee PF entered", "Employer PF not in net", "Net"],
            ["Ravi Patil", "₹15,500.00", "₹6,200.00", "₹9,300.00", EX["gross"], "₹1,800.00", "₹1,800.00", "₹28,700.00 after one half day and the entered employee PF"],
        ]),
        ("Advance ledger", [
            ["Date", "Type", "Payroll month", "Reference", "Debit", "Credit", "Balance"],
            ["01 Mar 2026", "Advance payment", "", "ADV-TRAIN-001", "", "₹10,000.00", "₹10,000.00"],
            ["30 Apr 2026", "Salary recovery", "April 2026", "NEFT-TRAIN-010", "₹2,500.00", "", "₹7,500.00"],
            ["31 May 2026", "Salary recovery", "May 2026", "NEFT-TRAIN-011", "₹2,500.00", "", "₹5,000.00"],
        ]),
        ("Recovery schedule", [
            ["Advance", "Plan", "Month", "Proposed", "Posted only when salary is fully paid"],
            ["₹10,000.00", "4 installments", "1", "₹2,500.00", "Yes"],
            ["₹10,000.00", "4 installments", "2", "₹2,500.00", "Yes"],
            ["₹5,000.00", "Full recovery", "1", "₹5,000.00", "Yes"],
            ["Insufficient net", "Carry forward", "1", "Only the amount net pay can cover", "Remainder stays outstanding"],
        ]),
        ("Wallet ledger", [
            ["Date", "Type", "Reference", "Credit", "Debit", "Posted balance", "Pending expense"],
            ["01 Mar 2026", "Fund allocation", "UTR-TRAIN-100", "₹50,000.00", "", "₹50,000.00", ""],
            ["05 Mar 2026", "Pending expense", "EXP-TRAIN-1", "", "", "₹50,000.00", "₹2,000.00"],
            ["08 Mar 2026", "Posted expense", "EXP-TRAIN-1", "", "₹2,000.00", "₹48,000.00", ""],
        ]),
        ("Expense report", [
            ["Claim", "Employee", "Amount", "Status", "Next role"],
            ["EXP-TRAIN-1", "Asha Kulkarni", "₹2,000.00", "pending manager", "Center Manager"],
            ["EXP-TRAIN-2", "Ravi Patil", "₹1,500.00", "pending director", "Director"],
            ["EXP-TRAIN-3", "Asha Kulkarni", "₹900.00", "pending payment", "Finance Team"],
        ]),
        ("Salary payment report", [
            ["Employee", "Approved net", "Paid", "Reference", "Wallet effect"],
            ["Asha Kulkarni", EX["one_absent_earned"], EX["one_absent_earned"], "NEFT-TRAIN-001", "None"],
            ["Ravi Patil", EX["half_earned"], "₹0.00", "", "None"],
        ]),
        ("Attendance correction", [
            ["Employee", "Date", "Original", "Requested", "Status", "Next role"],
            ["Asha Kulkarni", "15 Mar 2026", "Absent", "Present", "pending coordinator", "Center Coordinator"],
        ]),
        ("Settlement", [
            ["Component", "Amount", "Rule"],
            ["Pending salary", EX["exit"], "Demonstration for last working day 10 March at the sample gross"],
            ["Incentive, bonus, leave encashment, gratuity", "₹0.00", "Not automatic"],
            ["Outstanding advance", "₹5,000.00", "Deduct only if included on the settlement"],
            ["Notice recovery", "₹0.00", "Not automatic"],
            ["Net demonstration if advance is included", "See payroll manual before paying", "Finance records payment only after Director approval"],
        ]),
    ])
    slip = [
        ("h1", "Demonstration salary slip — simple structure"),
        ("p", "Software: SkillNexus ERP. Legal employer on this sample: Demonstration Employer. Employee: Asha Kulkarni. This is not a live slip."),
        ("table", [
            ["Item", "Amount"],
            ["Monthly gross", EX["gross"]],
            ["Month", "March 2026"],
            ["One absent day deduction", EX["one_absent_ded"]],
            ["Advance recovery", "₹0.00"],
            ["Net payable", EX["one_absent_earned"]],
            ["Payment status", "Demonstration only"],
        ]),
        ("note", "This sheet is not a statutory compliance certificate."),
    ]
    prof = [
        ("h1", "Demonstration salary slip — professional structure"),
        ("p", "Software: SkillNexus ERP. Legal employer: Demonstration Employer. Employee: Ravi Patil. Components are training numbers, not a statutory calculation."),
        ("table", [
            ["Item", "Amount"],
            ["Basic", "₹15,500.00"],
            ["HRA", "₹6,200.00"],
            ["Special allowance", "₹9,300.00"],
            ["Gross", EX["gross"]],
            ["One half-day deduction", EX["half_ded"]],
            ["Employee PF entered by Admin", "₹1,800.00"],
            ["Employer PF shown, not deducted", "₹1,800.00"],
            ["Net after half day and entered employee PF", "₹28,700.00"],
        ]),
        ("note", "28,700.00 = 30,500.00 earned after the half day, minus 1,800.00 entered employee PF. Employer PF is not subtracted again."),
    ]
    fnf = [
        ("h1", "Demonstration full and final statement"),
        ("p", "Employee: training record. Employer: Demonstration Employer. Software footer: SkillNexus ERP."),
        ("table", [
            ["Item", "Amount"],
            ["Salary for 10 payable days in March", EX["exit"]],
            ["Gratuity", "₹0.00 until an authorized amount is entered"],
            ["Leave encashment", "₹0.00 until an authorized amount is entered"],
            ["Outstanding advance included in this example", "₹5,000.00"],
            ["Notice recovery", "₹0.00"],
            ["Net if those figures are accepted", "₹5,000.00"],
        ]),
        ("note", "₹10,000.00 minus ₹5,000.00 outstanding advance is ₹5,000.00. Do not add statutory benefits that were not entered."),
    ]
    for stem, blocks in [
        ("Simple Salary Slip - Demonstration", slip),
        ("Professional Salary Slip - Demonstration", prof),
        ("Full and Final Statement - Demonstration", fnf),
    ]:
        kit.emit("14_Sample_Reports", stem, stem, blocks, "en")


def presentations():
    common = [
        ("What this application covers", ["Centers, team, attendance, routes, admissions, targets, tasks, leave, and expenses.", "Center Wallet is separate from payroll.", "Finance Team records approved payments on the web.", "Employees see only their own salary slip."]),
        ("Attendance rule", ["Punch In only: Punched In.", "8 hours or more: Present.", "4 hours to under 8: Half Day.", "Under 4 hours: Absent."]),
        ("Approval chains", ["Expense: employee, manager, coordinator, director, finance payment.", "Correction: manager, coordinator, director.", "Payroll: manager, coordinator, director, finance payment.", "A missing coordinator stops the chain."]),
        ("Payroll in one slide", ["Actual calendar days, not a fixed 30-day month.", "A full eligible month pays the full salary.", f"One absent day at {EX['gross']} in a 31-day month deducts {EX['one_absent_ded']}.", "Approved payroll is locked."]),
        ("What not to teach as a button", ["Finance does not add wallet funds.", "The web page pays one salary line, not a bulk selection.", "No automatic gratuity, PF rate, or leave encashment.", "Food and hostel screens are not available."]),
    ]
    decks = {
        "SkillNexus ERP Complete Training": [("Welcome", ["Integrated Skill Development & Workforce Management System.", kit.TAG, "Training name: SkillNexus ERP.", "Screens may still show the previous product name."]), ("Roles", ["Admin is organization-wide.", "Director, coordinator, manager, and finance are assigned to centers.", "Employee designations share one mobile role.", "Four designations submit admissions."]), *common, ("Practice", ["Use fictional people and banks.", "Do not record a production payment.", "Follow the role manual for the room you are teaching."])],
        "SkillNexus Management Training": [("Management room", ["Admin, Director, Coordinator, and Center Manager.", "Each center boundary still applies.", "Director is not organization-wide."]), ("Daily control", ["Attendance and routes.", "Admissions and targets.", "Tasks and expenses."]), ("Payroll control", ["Manager prepares the draft.", "Coordinator verifies.", "Director gives final approval.", "Salary configuration stays with Admin and Director."]), *common],
        "SkillNexus Finance Team Training": [("Finance room", ["Web panel only.", "Assigned centers only.", "Payment recording, not payment approval."]), ("Two payment lanes", ["Expenses after Director approval.", "Salary, advance, and settlement after their own approvals.", "Wallet expenses are not paid twice.", "Salary does not debit the wallet."]), ("How to record", ["Mode, Reference, and Date.", "Record payment on one line.", "Bank Excel is a download, not a transfer.", "Stop if the status is not approved."]), *common],
        "SkillNexus Payroll Management Training": [("Payroll room", ["Settings and salary: Admin and Director.", "Draft: Center Manager or Admin.", "Verify: Coordinator.", "Pay: Finance Team."]), ("Structures", ["Simple: one monthly gross.", "Professional: components must equal the gross.", "Statutory boxes are entered amounts.", "They are not a compliance certificate."]), ("Worked March example", [f"Gross {EX['gross']}.", f"Full month {EX['full']}.", f"One absent day earns {EX['one_absent_earned']}.", f"One half day earns {EX['half_earned']}."]), ("Advance and exit", ["Advance: employee, manager, coordinator, director, finance.", "Recovery posts after the salary line is fully paid.", "Settlement extras stay at zero until entered.", "History is not deleted."]), *common],
        "SkillNexus Employee Training": [("Your phone", ["Sign in with the Login ID.", "Punch In and Punch Out.", "Allow location for routes.", "Log out on a shared phone."]), ("Your work", ["Complete My Tasks.", "Submit leave and expenses.", "Submit admissions only if your designation is allowed.", "You cannot approve your own request."]), ("Your pay", ["Open My Salary.", "Read the deduction on your own slip.", "Request Advance when you need it.", "You cannot see another person's salary."]), *common],
    }
    mr_common = [
        ("उपस्थिती", ["फक्त Punch In म्हणजे Punched In.", "८ तास किंवा जास्त म्हणजे Present.", "४ तास ते ८ तासांपेक्षा कमी म्हणजे Half Day.", "४ तासांपेक्षा कमी म्हणजे Absent."]),
        ("मंजुरी", ["खर्च: कर्मचारी, Manager, Coordinator, Director, Finance.", "दुरुस्ती: Manager, Coordinator, Director.", "पगार: Manager, Coordinator, Director, Finance.", "Coordinator नसेल तर साखळी थांबते."]),
        ("पगार नियम", ["प्रत्यक्ष कॅलेंडर दिवस.", "पूर्ण महिन्याला पूर्ण पगार.", f"३१ दिवसांत एक गैरहजर कपात {EX['one_absent_ded']}.", "मंजूर पगार बंद होतो."]),
        ("बटण नाही", ["Finance Team वॉलेट भरत नाही.", "वेबवर एका ओळीचा भरणा.", "ग्रॅच्युइटी आपोआप नाही.", "अन्न आणि वसतिगृह पाने नाहीत."]),
    ]
    mr = {
        "SkillNexus ERP संपूर्ण प्रशिक्षण": [("स्वागत", ["Integrated Skill Development & Workforce Management System.", "प्रशिक्षण नाव SkillNexus ERP.", "स्क्रीनवर जुने नाव असू शकते.", kit.TAG]), ("भूमिका", ["Admin संपूर्ण संस्था.", "Director फक्त नेमलेली सेंटर.", "कर्मचारी पदनाम एकच मोबाइल भूमिका.", "चार पदनाम प्रवेश भरतात."]), *mr_common],
        "SkillNexus व्यवस्थापन प्रशिक्षण": [("खोली", ["Admin, Director, Coordinator, Center Manager.", "Director सर्व सेंटर पाहत नाही."]), ("दैनंदिन", ["उपस्थिती आणि मार्ग.", "प्रवेश आणि लक्ष्य.", "कामे आणि खर्च."]), ("पगार", ["Manager मसुदा तयार करतो.", "Coordinator तपासतो.", "Director अंतिम मंजुरी देतो.", "पगार रचना Admin आणि Director बदलतात."]), *mr_common],
        "SkillNexus Finance Team प्रशिक्षण": [("वित्त", ["फक्त वेब पॅनल.", "नेमलेली सेंटर.", "भरणा नोंदवणे, रक्कम मंजूर न करणे."]), ("दोन रांगा", ["Director नंतर खर्च.", "मंजुरीनंतर पगार, अ‍ॅडव्हान्स आणि सेटलमेंट.", "वॉलेट खर्च पुन्हा भरू नका.", "पगार वॉलेट बदलत नाही."]), ("नोंद", ["Mode, Reference, Date.", "एका ओळीवर Record payment.", "Bank Excel फाइल आहे, ट्रान्सफर नाही.", "स्थिती मंजूर नसेल तर थांबा."]), *mr_common],
        "SkillNexus पगार प्रशिक्षण": [("साखळी", ["रचना Admin किंवा Director.", "मसुदा Manager किंवा Admin.", "तपासणी Coordinator.", "भरणा Finance Team."]), ("रचना", ["Simple म्हणजे एक मासिक gross.", "Professional भाग gross इतके असतात.", "वैधानिक रक्कम भरलेली असते.", "हे कायदेशीर प्रमाणपत्र नाही."]), ("उदाहरण", [f"एकूण {EX['gross']}.", f"पूर्ण महिना {EX['full']}.", f"एक गैरहजर {EX['one_absent_earned']}.", f"एक अर्धा दिवस {EX['half_earned']}."]), ("अ‍ॅडव्हान्स", ["कर्मचारी, Manager, Coordinator, Director, Finance.", "लेजर पूर्ण पगार भरल्यावर.", "सेटलमेंट अतिरिक्त शून्य राहते.", "इतिहास हटवू नका."]), *mr_common],
        "SkillNexus कर्मचारी प्रशिक्षण": [("फोन", ["Login ID ने प्रवेश.", "Punch In आणि Punch Out.", "मार्गांसाठी Location परवानगी.", "सामायिक फोनवर Logout."]), ("काम", ["My Tasks पूर्ण करा.", "रजा आणि खर्च सादर करा.", "प्रवेश फक्त परवानगी असलेल्या पदनामासाठी.", "स्वतःची विनंती मंजूर करू नका."]), ("पगार", ["My Salary उघडा.", "आपल्या स्लिपवरील कपात वाचा.", "Request Advance वापरा.", "दुसऱ्याचा पगार दिसत नाही."]), *mr_common],
    }
    out = HERE / "06_Training_Presentations"
    for title, slides in decks.items():
        kit.write_pptx(out / f"{title} - English.pptx", title, slides)
    for title, slides in mr.items():
        kit.write_pptx(out / f"{title} - Marathi.pptx", title, slides)


def trainer():
    en = [
        ("h1", "How to conduct the training"),
        ("p", "Teach one role at a time. Keep the other role manuals closed so salary and bank screens are not shown to employees. Use fictional names. If a live screen shows the previous product name, say that the training name is SkillNexus ERP and the installed name has not been changed."),
        ("h1", "Sequence and duration"),
        ("table", [
            ["Session", "Audience", "Duration", "Demonstration"],
            ["1. Login and attendance", "Everyone", "90 minutes", "Punch In and Punch Out"],
            ["2. Admissions, targets, tasks", "Relevant roles", "90 minutes", "One draft and one task"],
            ["3. Expenses and wallet", "Manager, coordinator, director, admin, finance", "90 minutes", "Read a ledger; do not move production money"],
            ["4. Payroll configuration", "Admin and Director", "60 minutes", "Simple and professional settings"],
            ["5. Attendance correction", "Manager, coordinator, director", "60 minutes", "One training correction"],
            ["6. Monthly salary", "Manager, coordinator, director", "90 minutes", "Draft, verify, approve"],
            ["7. Finance payment", "Finance Team", "60 minutes", "One line and Bank Excel"],
            ["8. Advance and settlement", "All payroll roles", "60 minutes", "Recovery posts only after full payment"],
        ]),
        ("h1", "Questions to ask"),
        ("bullets", [
            "How many hours make Present?",
            "Who can skip the coordinator?",
            "Does a pending expense reduce the posted wallet balance?",
            "Does Record payment send money?",
            "What does a full February pay?",
            "When does advance recovery reach the ledger?",
        ]),
        ("h1", "Completion"),
        ("p", "A person is complete when they can finish the exercise for their role without opening a module their role cannot use."),
    ]
    mr = [
        ("h1", "प्रशिक्षण कसे द्यावे"),
        ("p", "एका वेळी एक भूमिका शिकवा. कर्मचाऱ्यांसमोर पगार रचना किंवा बँक पान उघडू नका. काल्पनिक नावे वापरा. स्क्रीनवर जुने नाव दिसले तर सांगा की प्रशिक्षण नाव SkillNexus ERP आहे."),
        ("h1", "क्रम"),
        ("steps", [
            "लॉगिन आणि उपस्थिती.",
            "प्रवेश, लक्ष्य आणि कामे.",
            "खर्च आणि वॉलेट.",
            "पगार रचना.",
            "उपस्थिती दुरुस्ती.",
            "मासिक पगार.",
            "वित्त भरणा.",
            "अ‍ॅडव्हान्स आणि अंतिम देय.",
        ]),
        ("h1", "विचारा"),
        ("bullets", ["Present ला किती तास?", "Coordinator वगळता येतो का?", "Record payment पैसे पाठवते का?", "पूर्ण फेब्रुवारीला किती पगार?", "वसुली लेजरवर कधी जाते?"]),
    ]
    both("09_Trainer_Guide", "SkillNexus ERP Trainer Guide", "SkillNexus ERP Trainer Guide", "SkillNexus ERP प्रशिक्षक मार्गदर्शिका", en, mr)


def screenshot_log():
    text = """# Screenshot log

SkillNexus ERP training kit

Preparation date: 17 December 2026

Source commit reviewed: 6ed2ddcf72cb26de649f641b55594b5cacfdc580

## Rule

Screenshots in this folder must be captured from a running application. No screenshot in this kit was drawn or invented.

## Captured screenshots

These were captured from the local web panel at http://127.0.0.1:8000 on 17 December 2026. The local database contained demonstration centers only. The page title still says Param FieldTrack. That mismatch is kept on purpose.

| Figure | File | Role | Path | What it shows |
| --- | --- | --- | --- | --- |
| 1 | Fig01_Admin_Main_Dashboard.png | Admin | Main Dashboard | Center, employee, attendance, admission, and wallet totals for Demo Center and Other Center |
| 2 | Fig02_Admin_Payroll.png | Admin | Payroll Management → Payroll | Payroll section buttons and December 2026 dashboard totals |
| 3 | Fig03_Admin_Center_Wallet.png | Admin | Center Wallet | Overview totals and the Add Funds action on each center |
| 4 | Fig04_Admin_Team_Management.png | Admin | People → Team Management | Demonstration users, Login ID, role, and center |
| 5 | Fig05_Admin_Expenses.png | Admin | Expenses | Tabs Pending Payment, Approved, Rejected, Paid, and History |
| 6 | Fig06_Account_Menu.png | Admin | Account menu | Profile, Account Settings, Change Password, and Logout |
| 7 | Fig07_Web_Login.png | Signed out | /admin/login | Login ID, Password, Remember Me, and Sign In |

## Why the other requested screenshots were not captured

The mobile application was not opened, so Punch In, routes, admissions, tasks, leave, My Salary, and mobile payroll were not pictured. The local database has no Finance Team user, and this task does not create one. No salary, bank detail, payment, correction, or settlement was entered, so those screens were not pictured with live rows. Drawing them would have been a fabricated screenshot.

## What to do before a classroom that needs pictures

1. Use a training database with fictional people.
2. Sign in as each role.
3. Capture the screen.
4. Cover any real mobile number, account number, or salary before placing the image here.
5. Write the figure number, role, navigation path, and expected result under the image.
6. If the screen still shows the previous product name, keep the image and record the mismatch. Do not repaint the name.

## Screens still not pictured

Director, Coordinator, Center Manager, Finance Team, and employee dashboards. Mobile Punch In, routes, admissions, targets, tasks, leave, and My Salary. Payroll Settings, Employee Salary, Bank Details, Holiday Calendar, Attendance Correction, Generate Monthly Payroll, a populated salary sheet, Salary Approvals, Salary Payments, Bank Excel, Salary Advance, Advance Ledger, Full & Final Settlement, and a notification with a payroll event. Center Dashboard and Wallet Ledger were not opened as separate figures. The wallet overview in Figure 3 is the captured wallet screen.

## Branding mismatch to expect

The training documents say SkillNexus ERP. The installed web panel, mobile app, and some existing exports can still show the previous product name. That difference is expected until a separate branding change is approved. This documentation task does not change those screens.
"""
    path = HERE / "08_Screenshots" / "SCREENSHOT_LOG.md"
    path.parent.mkdir(parents=True, exist_ok=True)
    path.write_text(text, encoding="utf-8")


def verification():
    en = [
        ("h1", "Source reviewed"),
        ("p", f"Commit {kit.COMMIT}. Application {kit.APP}. Local source was read. The full application was not clicked through for this kit. Payroll examples were recalculated with the same integer half-unit rule used by the payroll calculator."),
        ("h1", "Branding"),
        ("p", "Training files use SkillNexus ERP, the tagline Everything in One Ecosystem., and Codevizor Technologies Pvt. Ltd. There is no approved logo file in the project, so the documents use a text wordmark. Sample salary records use Demonstration Employer as the legal employer. The installed application can still show the previous product name."),
        ("h1", "Unverified or incomplete for training purposes"),
        ("bullets", [
            "No live screenshots.",
            "Bulk salary payment, payroll reopen, and payroll reversal have no dedicated web forms.",
            "Bank Excel was not opened in a bank portal.",
            "Named statutory and separate payroll report pages are not separate screens. Payroll Reports shows an audit list.",
            "The mobile Attendance Correction button submits yesterday as Present from 09:00 to 18:00.",
            "Food and hostel screens are not implemented.",
            "Project Head has no current module.",
            "Statutory rates, gratuity, leave encashment, and notice recovery are not calculated by the application.",
            "Production was not migrated or used.",
            "A full Laravel test suite was not re-run for this documentation task.",
        ]),
        ("h1", "Recommended schedule"),
        ("p", "Day 1: all staff login and attendance. Day 2: admissions, tasks, and expenses for the roles that use them. Day 3: management payroll. Day 4: finance payments and wallet reading. Day 5: assessment and supervised practice."),
    ]
    both("15_Training_Verification", "SkillNexus ERP Training Verification", "SkillNexus ERP Training Verification", "SkillNexus ERP प्रशिक्षण पडताळणी", en, en)


def quick_guides():
    guides = {
        "Admin": ["Centers and users.", "Payroll Settings and Employee Salary.", "Add Funds.", "Do not record salary payments.", "Do not delete payroll history."],
        "Director": ["Directed centers only.", "Final approval for corrections, payroll, advances, settlements, and expenses.", "No Add Funds.", "No payment recording.", "No self-approval."],
        "Finance Team": ["Web only.", "Expenses after Director approval.", "Salary Payments: one Record payment.", "Bank Excel downloads a file.", "No wallet and no salary approval."],
        "Center Coordinator": ["Verify corrections and salary sheets.", "A missing coordinator stops the flow.", "Start the manager's own correction or settlement.", "No salary editing."],
        "Center Manager": ["Punch and review attendance.", "Request corrections.", "Generate the draft.", "Do not edit salary or original punches.", "Submit to the coordinator."],
        "Employees": ["Punch In and Punch Out.", "My Tasks, Leave, Expenses.", "My Salary is your slip only.", "Admissions only for Trainer, Mobilizer, Housekeeper, and MIS."],
        "Attendance": ["8 hours Present.", "4 to under 8 Half Day.", "Under 4 Absent.", "Punch In only is Punched In."],
        "Admissions": ["Submit: Trainer, Mobilizer, Housekeeper, MIS.", "Reviewer confirms, rejects, or reverts.", "Other designations cannot submit."],
        "Tasks": ["Director or coordinator assigns managers.", "Manager assigns employees.", "Only the assignee completes.", "Due today is not overdue."],
        "Expenses": ["Employee, manager, coordinator, director, finance payment.", "Do not pay a wallet expense again."],
        "Center Wallet": ["Admin uses Add Funds.", "Posted balance and pending expenses are different.", "Finance Team has no wallet page.", "Salary does not debit the wallet."],
        "Monthly Payroll": ["Actual calendar days.", "Full month pays the full salary.", "Pending corrections block submission.", "Coordinator then Director then Finance."],
        "Attendance Correction": ["Manager requests.", "Coordinator verifies.", "Director decides.", "Original punch remains.", "Mobile button submits yesterday as Present 09:00 to 18:00."],
        "Salary Payment": ["Finance Team only.", "Mode, Reference, Date.", "One line on the web page.", "Does not send a bank transfer.", "Does not change the wallet."],
        "Salary Advance": ["Employee, manager, coordinator, director, finance.", "Manager's own request starts at coordinator.", "Ledger posts after the salary is fully paid."],
        "Full and Final Settlement": ["Manager starts, coordinator verifies, director approves, finance pays.", "Manager's own settlement starts with the coordinator.", "Gratuity and leave encashment stay zero until entered."],
    }
    for name, lines in guides.items():
        both("13_Quick_Reference_Guides", f"SkillNexus ERP Quick Guide - {name}", f"SkillNexus ERP Quick Guide — {name}", f"SkillNexus ERP संक्षिप्त मार्गदर्शक — {name}", quick(name, lines, "en"), quick(name, lines, "mr"))


def build():
    for folder in kit.FOLDERS:
        (HERE / folder).mkdir(parents=True, exist_ok=True)
    both("01_Complete_User_Manuals", "SkillNexus ERP Complete User Manual", "SkillNexus ERP Complete User Manual", "SkillNexus ERP संपूर्ण वापरकर्ता पुस्तक", complete_manual("en"), complete_manual("mr"))
    for role in roles():
        both("02_Role_Wise_Manuals", f"SkillNexus ERP {role['en']} Training Manual", f"SkillNexus ERP {role['en']} Training Manual", f"SkillNexus ERP {role['mr']} प्रशिक्षण पुस्तक", role_blocks(role, "en"), role_blocks(role, "mr"))
    module_map = [
        ("Attendance Management", attendance),
        ("Employee Routes and Live Tracking", None),
        ("Admissions Management", None),
        ("Admission Targets", None),
        ("Task Management", None),
        ("Leave Management", None),
        ("Expense Management", None),
        ("Center Wallet Management", None),
    ]
    # operations order: center, team, routes, leave, admissions, targets, tasks, expenses, wallet
    ops_en = operations("en")
    ops_mr = operations("mr")
    named = [
        ("Center Management", 0),
        ("Team Management", 1),
        ("Employee Routes and Live Tracking", 2),
        ("Leave Management", 3),
        ("Admissions Management", 4),
        ("Admission Targets", 5),
        ("Task Management", 6),
        ("Expense Management", 7),
        ("Center Wallet Management", 8),
    ]
    for name, index in named:
        both("03_Module_Wise_Manuals", f"SkillNexus ERP {name}", f"SkillNexus ERP {name}", f"SkillNexus ERP {name}", ops_en[index], ops_mr[index])
    both("03_Module_Wise_Manuals", "SkillNexus ERP Attendance Management", "SkillNexus ERP Attendance Management", "SkillNexus ERP उपस्थिती व्यवस्थापन", attendance("en"), attendance("mr"))
    both("04_Payroll_Training", "SkillNexus ERP Payroll and Salary Management", "SkillNexus ERP Payroll and Salary Management", "SkillNexus ERP पगार आणि वेतन व्यवस्थापन", payroll_manual("en"), payroll_manual("mr"))
    both("03_Module_Wise_Manuals", "SkillNexus ERP Attendance Correction", "SkillNexus ERP Attendance Correction", "SkillNexus ERP उपस्थिती दुरुस्ती", payroll_manual("en"), payroll_manual("mr"))
    both("03_Module_Wise_Manuals", "SkillNexus ERP Salary Advance Management", "SkillNexus ERP Salary Advance Management", "SkillNexus ERP पगार अ‍ॅडव्हान्स", payroll_manual("en"), payroll_manual("mr"))
    both("03_Module_Wise_Manuals", "SkillNexus ERP Full and Final Settlement", "SkillNexus ERP Full and Final Settlement", "SkillNexus ERP पूर्ण आणि अंतिम देय", payroll_manual("en"), payroll_manual("mr"))
    both("05_Finance_Training", "SkillNexus ERP Finance Team Management", "SkillNexus ERP Finance Team Management", "SkillNexus ERP वित्त विभाग व्यवस्थापन", finance_manual("en"), finance_manual("mr"))
    both("03_Module_Wise_Manuals", "SkillNexus ERP Finance Team Management", "SkillNexus ERP Finance Team Management", "SkillNexus ERP वित्त विभाग", finance_manual("en"), finance_manual("mr"))
    both("10_SOP", "SkillNexus ERP Daily Weekly Monthly SOP", "SkillNexus ERP Daily, Weekly, and Monthly SOP", "SkillNexus ERP दैनंदिन साप्ताहिक मासिक कार्यपद्धती", sop("en"), sop("mr"))
    both("11_Practical_Exercises", "SkillNexus ERP Practical Exercises", "SkillNexus ERP Practical Exercises", "SkillNexus ERP प्रात्यक्षिक", exercises("en"), exercises("mr"))
    for key, title in [
        ("admin", "Admin"), ("director", "Director"), ("finance", "Finance Team"),
        ("coordinator", "Center Coordinator"), ("manager", "Center Manager"),
        ("employee", "Employees"), ("payroll", "Payroll Management"),
    ]:
        both("12_Training_Assessments", f"SkillNexus ERP Assessment - {title}", f"SkillNexus ERP Assessment — {title}", f"SkillNexus ERP चाचणी — {title}", assessment(title, questions(key), "en"), assessment(title, questions(key), "mr"))
    kit.workbook(HERE / "15_Training_Verification" / "SkillNexus ERP Role and Permission Matrix.xlsx", [("Permissions", matrix_rows())])
    both("15_Training_Verification", "SkillNexus ERP Role and Permission Matrix", "SkillNexus ERP Role and Permission Matrix", "SkillNexus ERP भूमिका आणि परवानगी", [("h1", "Permission matrix"), ("table", matrix_rows()), ("p", LIMITS)], [("h1", "परवानगी तक्ता"), ("table", matrix_rows()), ("p", LIMITS)])
    diagrams()
    samples()
    presentations()
    trainer()
    quick_guides()
    screenshot_log()
    verification()
    readme = HERE / "README.md"
    readme.write_text(
        f"# {kit.WORDMARK} training kit\n\n{kit.TAG}\n\n{kit.DEV}\n\nVersion 1.0 · {kit.DATE}\n\nSource commit `{kit.COMMIT}`.\n\n"
        "The installed application may still show the previous product name. Training documents use SkillNexus ERP.\n\n"
        "There is no approved logo file in the project. Covers use a text wordmark.\n\n"
        "Open 15_Training_Verification for limits and the screenshot log in 08_Screenshots.\n",
        encoding="utf-8",
    )
    zip_path = HERE.parent / "SkillNexus_Complete_Training_Kit.zip"
    if zip_path.exists():
        zip_path.unlink()
    with zipfile.ZipFile(zip_path, "w", zipfile.ZIP_DEFLATED) as archive:
        for path in HERE.rglob("*"):
            if path.is_file() and path.suffix not in {".py"} and "__pycache__" not in path.parts:
                archive.write(path, Path("docs") / "training" / path.relative_to(HERE))
    print(f"ZIP {zip_path} {zip_path.stat().st_size}")


if __name__ == "__main__":
    build()
