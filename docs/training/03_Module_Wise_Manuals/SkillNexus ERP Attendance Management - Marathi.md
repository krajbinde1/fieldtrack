# SkillNexus ERP उपस्थिती व्यवस्थापन

**SkillNexus ERP**

*Everything in One Ecosystem.*

Developed by Codevizor Technologies Pvt. Ltd.

Version 1.0 · 17 December 2026

Application reviewed: Mobile 1.0.12 (build 21); web panel on the same source commit

Source commit reviewed: `6ed2ddcf72cb26de649f641b55594b5cacfdc580`

> This training kit uses the SkillNexus ERP name. The installed application still shows the previous product name on many screens. Keep those screenshots as they are. Do not treat the on-screen name as a documentation error.

## उपस्थिती

### Purpose

अर्ज Punch In, Punch Out आणि कामाचा कालावधी नोंदवतो. स्थिती सर्व्हर ठरवतो.

### Authorized roles

Employee आणि Center Manager पंच करू शकतात. Admin, Director आणि Center Coordinator आपल्या सेंटरची उपस्थिती पाहू शकतात. Finance Team पंच करत नाही.

### Navigation path

मोबाइल डॅशबोर्ड → Attendance. देखरेखीसाठी वेब पॅनल → Attendance.

### Prerequisites

सक्रिय कर्मचारी किंवा Center Manager, Location परवानगी आणि GPS.

### Screenshot

> **No application screenshot is embedded in this section. See 08_Screenshots/SCREENSHOT_LOG.md. Do not use a drawn picture as if it were the application.**

### Step-by-step instructions

1. Attendance उघडा.
2. कामाच्या सुरुवातीला Punch In दाबा आणि Location परवानगी द्या.
3. कामाच्या शेवटी Punch Out दाबा.
4. स्थिती आणि कालावधी वाचा. Present स्वतः ठरवू नका.
5. आधीच्या दिवसांसाठी history उघडा.

### Important fields

- Punch In
- Punch Out
- Duration
- Status: Punched In, Present, Half Day, Absent, Leave, Weekly Off

### Expected result

पंच वेळेसह साठतो. Punch Out नंतर स्थिती कालावधीच्या नियमानुसार येते.

### Approval workflow

सामान्य पंचला मंजुरी नको. चुकीचा किंवा राहिलेला पंच फक्त Attendance Correction ने दुरुस्त होतो.

### Important rules

- फक्त Punch In असेल तर स्थिती Punched In.
- ८ तास किंवा जास्त (४८० मिनिटे) म्हणजे Present.
- ४ तास ते ८ तासांपेक्षा कमी (२४० ते ४७९ मिनिटे) म्हणजे Half Day.
- ४ तासांपेक्षा कमी किंवा बंद कामकाजाच्या दिवशी पंच नसेल तर Absent.
- आधीच Leave किंवा Weekly Off असेल तर ती स्थिती राहते.
- आजचा दिवस अंतिम Absent होत नाही. दिवस कालच्या तारखेपूर्वी बंद होतो.
- Center Manager मूळ उपस्थिती ओळ संपादित करत नाही.

### Access restrictions

व्यक्ती फक्त आपल्या सेंटरची परवानगी असलेली उपस्थिती पाहते.

### Common mistakes

- तास कमी असताना Present अपेक्षित करणे.
- Location बंद करून रूट मागणे.

### Troubleshooting

- Punch In अयशस्वी झाल्यास इंटरनेट आणि Location तपासा.
- दिवस बंद झाल्यावर स्थिती चुकीची वाटली तर Attendance Correction द्या.

### Practical exercise

प्रशिक्षण फोनवर Punch In, नंतर Punch Out करून स्थिती वाचा.

### Frequently asked questions

- प्रश्न: ७ तास Present आहे का? उत्तर: नाही. Present ८ तासांपासून.
- प्रश्न: ४ तास Half Day आहे का? उत्तर: होय.
