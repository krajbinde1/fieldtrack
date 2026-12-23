# -*- coding: utf-8 -*-
"""Generate Checklist B master JSON from the approved Marathi questionnaire."""
import json
from pathlib import Path

SECTIONS = [
    ("B1", "पायाभूत सुविधा आणि ब्रँडिंग", "Infrastructure and Branding", "Guidelines 5.2.1", "centre"),
    ("B2", "सुरक्षा, आरोग्य आणि स्वच्छता", "Safety, Health and Hygiene", "Guidelines 5.2.1", "centre"),
    ("B3", "CCTV अनुपालन", "CCTV Compliance", "Guidelines 5.2.1 and 10.6", "centre"),
    ("B4", "बायोमेट्रिक आणि उपस्थिती", "Biometric and Attendance", "Guidelines 10.5.6", "centre"),
    ("B5", "प्रशिक्षक आणि प्रशिक्षण गुणवत्ता", "Trainers and Training Quality", "Guidelines 5.2.2 and 5.2.3", "batch"),
    ("B6", "दैनंदिन सेंटर व्यवस्थापन", "Daily Centre Management", "Guidelines 10.5.7", "centre"),
    ("B7", "निरीक्षण आणि गुणवत्ता व्यवस्थापन", "Inspection and Quality Management", "Guidelines 5.2.1, 10.5 and 10.6", "centre"),
    ("B8", "प्रवेश, प्रमाणपत्र आणि रोजगार", "Admission, Certification and Employment", "Maharashtra EOI Section 4.1", "batch"),
    ("B9", "विद्यार्थी सुविधा, OJT आणि मूल्यांकन", "Candidate Facilities, OJT and Assessment", "Guidelines 5.2.4 to 5.2.8", "batch"),
    ("B10", "पूर्वतपासणी आणि मागील निरीक्षण", "Due Diligence and Previous Inspection", "Draft SOP", "centre"),
    ("B11", "विद्यार्थ्यांच्या कागदपत्रांची पडताळणी", "Candidate Document Verification", "Draft SOP", "candidate"),
    ("B12", "बॅच, प्रशिक्षण आणि मूल्यांकन पडताळणी", "Batch, Training and Assessment Verification", "Draft SOP", "batch"),
    ("B13", "विद्यार्थी हक्क, सुविधा आणि OJT", "Candidate Rights, Facilities and OJT", "Draft SOP", "batch"),
    ("B14", "निवासी वसतिगृह अनुपालन", "Residential Hostel Compliance", "Draft SOP", "centre"),
    ("B15", "भोजनालय आणि भोजन गुणवत्ता", "Mess and Food Quality", "Draft SOP", "centre"),
]

# code, section, mr, en, scope, applicability, answer_type, evidence
QUESTIONS = [
    ("B01", "B1", "सेंटरमधील DDU-GKY ब्रँडिंग निर्धारित निकषांनुसार आहे का?", "Is the DDU-GKY branding at the centre as per the prescribed criteria?", "centre", "always", "compliance", "photo"),
    ("B02", "B1", "सेंटरचा आराखडा निर्धारित निकषांनुसार आहे का?", "Is the centre layout as per the prescribed criteria?", "centre", "always", "compliance", "photo"),
    ("B03", "B1", "सेंटरमध्ये निर्धारित रंगसंगती वापरण्यात आली आहे का?", "Has the prescribed colour scheme been used at the centre?", "centre", "always", "compliance", "photo"),
    ("B04", "B1", "वर्गखोल्यांमध्ये आवश्यक फर्निचर उपलब्ध आहे का?", "Is the required furniture available in the classrooms?", "centre", "always", "quantity", "photo"),
    ("B05", "B1", "आवश्यक संख्येने थिअरी वर्गखोल्या उपलब्ध आहेत का?", "Are the required number of theory classrooms available?", "centre", "always", "quantity", "photo"),
    ("B06", "B1", "संबंधित ट्रेडची प्रॅक्टिकल लॅब उपलब्ध आहे का?", "Is the practical laboratory for the related trade available?", "centre", "always", "compliance", "photo"),
    ("B07", "B1", "संगणक लॅबमध्ये आवश्यक संख्येने कार्यरत संगणक उपलब्ध आहेत का?", "Are the required number of functional computers available in the computer laboratory?", "centre", "always", "quantity", "photo"),
    ("B08", "B1", "संबंधित ट्रेडसाठी आवश्यक प्रशिक्षण उपकरणे उपलब्ध आहेत का?", "Are the required training equipment for the related trade available?", "centre", "always", "quantity", "photo"),
    ("B09", "B1", "प्रशिक्षणासाठी आवश्यक शिक्षण साहित्य व साधने उपलब्ध आहेत का?", "Are the required learning materials and aids available for training?", "centre", "always", "compliance", "document"),
    ("B10", "B1", "प्रोजेक्टर किंवा आवश्यक प्रोजेक्शन सुविधा उपलब्ध व कार्यरत आहे का?", "Is a projector or the required projection facility available and functional?", "centre", "always", "compliance", "photo"),
    ("B11", "B1", "आवश्यक प्रती काढण्याची सुविधा उपलब्ध आहे का?", "Is the required photocopying facility available?", "centre", "always", "compliance", "photo"),
    ("B12", "B1", "इंटरनेट सुविधा व इंटरनेटचा वेग निर्धारित निकषांनुसार आहे का?", "Are the internet facility and internet speed as per the prescribed criteria?", "centre", "always", "measurement", "document"),
    ("B13", "B1", "विद्यार्थ्यांना इंटरनेट आणि ई-मेल वापरण्याची सुविधा उपलब्ध आहे का?", "Is the facility for candidates to use the internet and e-mail available?", "centre", "always", "compliance", "photo"),
    ("B14", "B1", "वीजपुरवठा खंडित झाल्यास आवश्यक पर्यायी वीजपुरवठ्याची सुविधा कार्यरत आहे का?", "Is the required backup power facility functional in case of power failure?", "centre", "always", "compliance", "photo"),
    ("B15", "B1", "सेंटरमध्ये आवश्यक प्रवेश नियंत्रण व्यवस्था आहे का?", "Is the required access-control arrangement available at the centre?", "centre", "always", "compliance", "photo"),
    ("B16", "B1", "MoRD ERP वापरण्यासाठी आवश्यक इंटरनेट जोडणी उपलब्ध आहे का?", "Is the required internet connection available for using MoRD ERP?", "centre", "always", "compliance", "document"),
    ("B17", "B2", "आवश्यक अग्निशमन उपकरणे उपलब्ध व वापरण्यायोग्य आहेत का?", "Are the required fire-safety equipment available and usable?", "centre", "always", "quantity", "photo"),
    ("B18", "B2", "प्रथमोपचार पेटी उपलब्ध व वापरण्यायोग्य आहे का?", "Is the first-aid box available and usable?", "centre", "always", "compliance", "photo"),
    ("B19", "B2", "सुरक्षित व स्वच्छ पिण्याच्या पाण्याची सुविधा उपलब्ध आहे का?", "Is a safe and clean drinking-water facility available?", "centre", "always", "compliance", "photo"),
    ("B20", "B2", "आवश्यक स्वच्छतागृहांची सुविधा उपलब्ध आहे का?", "Are the required toilet facilities available?", "centre", "always", "quantity", "photo"),
    ("B21", "B2", "प्रशिक्षण केंद्रामध्ये आवश्यक स्वच्छता राखली जाते का?", "Is the required cleanliness maintained at the training centre?", "centre", "always", "compliance", "photo"),
    ("B22", "B2", "लागू निकषांनुसार कॅन्टीनची सुविधा उपलब्ध आहे का?", "Is the canteen facility available as per the applicable criteria?", "centre", "always", "compliance", "photo"),
    ("B23", "B3", "वर्गखोल्यांमधील CCTV रेकॉर्डिंग व्यवस्थित सुरू आहे का?", "Is CCTV recording in the classrooms functioning properly?", "centre", "always", "compliance", "document"),
    ("B24", "B3", "प्रॅक्टिकल लॅबमधील CCTV रेकॉर्डिंग कार्यरत आहे का?", "Is CCTV recording in the practical laboratory functional?", "centre", "always", "compliance", "document"),
    ("B25", "B3", "आवश्यक सार्वजनिक भागातील CCTV रेकॉर्डिंग कार्यरत आहे का?", "Is CCTV recording in the required common areas functional?", "centre", "always", "compliance", "document"),
    ("B26", "B3", "निरीक्षणादरम्यान संबंधित CCTV रेकॉर्डिंगची पडताळणी करण्यात आली आहे का?", "Was the related CCTV recording verified during the inspection?", "centre", "always", "compliance", "document"),
    ("B27", "B4", "निर्धारित आधार-सक्षम बायोमेट्रिक किंवा चेहरा ओळखणारी उपस्थिती प्रणाली कार्यरत आहे का?", "Is the prescribed Aadhaar-enabled biometric or face-recognition attendance system functional?", "centre", "always", "compliance", "document"),
    ("B28", "B4", "विद्यार्थ्यांची उपस्थिती निर्धारित अधिकृत प्रणालीद्वारे घेतली जाते का?", "Is candidate attendance recorded through the prescribed authorised system?", "batch", "training_started", "compliance", "document"),
    ("B29", "B4", "प्रशिक्षकांची उपस्थिती निर्धारित अधिकृत प्रणालीद्वारे घेतली जाते का?", "Is trainer attendance recorded through the prescribed authorised system?", "trainer", "training_started", "compliance", "document"),
    ("B30", "B4", "उपस्थितीमध्ये भौगोलिक स्थानाची नोंद होते का?", "Is geographic location recorded with attendance?", "centre", "always", "compliance", "document"),
    ("B31", "B4", "उपस्थितीची तारीख व वेळ योग्य प्रकारे नोंदवली जाते का?", "Are the attendance date and time recorded correctly?", "centre", "always", "compliance", "document"),
    ("B32", "B4", "उपस्थितीची माहिती निर्धारित अधिकृत प्रणालीवर रिअल-टाइममध्ये पाठवली जाते का?", "Is attendance information sent to the prescribed authorised system in real time?", "centre", "always", "compliance", "document"),
    ("B33", "B5", "प्रशिक्षकांकडे संबंधित ट्रेडसाठी आवश्यक पात्रता, ज्ञान आणि कौशल्य आहे का?", "Do the trainers have the required qualification, knowledge and skill for the related trade?", "trainer", "training_started", "trainer", "document"),
    ("B34", "B5", "प्रशिक्षकांकडे आवश्यक Domain ToT प्रमाणपत्र आहे का?", "Do the trainers have the required Domain ToT certificate?", "trainer", "training_started", "trainer", "document"),
    ("B35", "B5", "प्रशिक्षणाचा अभ्यासक्रम NSQF नुसार आहे का?", "Is the training curriculum as per NSQF?", "batch", "always", "compliance", "document"),
    ("B36", "B5", "प्रशिक्षणाचा अभ्यासक्रम संबंधित ट्रेड आणि उद्योगांच्या गरजांनुसार आहे का?", "Is the training curriculum aligned with the related trade and industry requirements?", "batch", "always", "compliance", "document"),
    ("B37", "B5", "अभ्यासक्रमाला संबंधित मान्यताप्राप्त संस्थेचे आवश्यक प्रमाणीकरण आहे का?", "Does the curriculum have the required certification from the related recognised institution?", "batch", "always", "compliance", "document"),
    ("B38", "B5", "प्रशिक्षकांची कामगिरी आणि विद्यार्थ्यांच्या प्रशिक्षणानंतरच्या प्रगतीचे परीक्षण केले जाते का?", "Are trainer performance and candidates' post-training progress reviewed?", "batch", "training_started", "compliance", "document"),
    ("B39", "B5", "कमी कामगिरी असलेल्या प्रशिक्षक व विद्यार्थ्यांसाठी आवश्यक सुधारात्मक उपाय केले जातात का?", "Are the required corrective measures taken for trainers and candidates with low performance?", "batch", "training_started", "compliance", "document"),
    ("B40", "B6", "सेंटर उघडण्याची दैनंदिन ऑनलाइन नोंद केली जाते का?", "Is the daily online record of centre opening maintained?", "centre", "centre_operational", "compliance", "document"),
    ("B41", "B6", "सेंटर बंद करण्याची दैनंदिन ऑनलाइन नोंद केली जाते का?", "Is the daily online record of centre closing maintained?", "centre", "centre_operational", "compliance", "document"),
    ("B42", "B6", "वर्गखोल्यांची आवश्यक दैनंदिन छायाचित्रे उपलब्ध आहेत का?", "Are the required daily photographs of classrooms available?", "centre", "training_started", "compliance", "photo"),
    ("B43", "B6", "प्रॅक्टिकल लॅबची आवश्यक दैनंदिन छायाचित्रे उपलब्ध आहेत का?", "Are the required daily photographs of the practical laboratory available?", "centre", "training_started", "compliance", "photo"),
    ("B44", "B6", "आवश्यक छायाचित्रांमध्ये भौगोलिक स्थान, तारीख आणि वेळ नोंदवलेली आहे का?", "Do the required photographs record geographic location, date and time?", "centre", "training_started", "compliance", "photo"),
    ("B45", "B7", "विद्यार्थ्यांचे समुपदेशन सुरू करण्यापूर्वी Q-Team कडून सेंटरचे आवश्यक पायाभूत सुविधा प्रमाणीकरण झाले आहे का?", "Was the required infrastructure certification of the centre completed by the Q-Team before candidate counselling started?", "centre", "always", "compliance", "document"),
    ("B46", "B7", "आवश्यक निरीक्षण अहवाल अधिकृत पोर्टलवर अपलोड केले आहेत का?", "Have the required inspection reports been uploaded on the authorised portal?", "centre", "centre_operational", "compliance", "document"),
    ("B47", "B7", "PIA Q-Team कडून आवश्यक मासिक निरीक्षण करण्यात आले आहे का?", "Has the required monthly inspection been carried out by the PIA Q-Team?", "centre", "centre_operational", "compliance", "document"),
    ("B48", "B7", "सेंटर मॅनेजरकडून आवश्यक साप्ताहिक अनुपालन अहवाल दिले जातात का?", "Are the required weekly compliance reports submitted by the Centre Manager?", "centre", "centre_operational", "compliance", "document"),
    ("B49", "B7", "प्रशिक्षकांकडून आवश्यक साप्ताहिक अनुपालन अहवाल दिले जातात का?", "Are the required weekly compliance reports submitted by the trainers?", "centre", "training_started", "compliance", "document"),
    ("B50", "B7", "Q-Team स्वतंत्र व आवश्यक प्रशिक्षण घेतलेली आहे का?", "Is the Q-Team independent and trained as required?", "centre", "always", "compliance", "document"),
    ("B51", "B7", "मागील निरीक्षणामध्ये आढळलेल्या त्रुटींची आवश्यक पूर्तता करण्यात आली आहे का?", "Have the deficiencies found in the previous inspection been rectified as required?", "centre", "previous_inspection", "compliance", "document"),
    ("B52", "B7", "लागू अधिकृत निरीक्षणासाठी Kaushal Bharat Inspection App वापरण्यात आले आहे का?", "Was the Kaushal Bharat Inspection App used for the applicable official inspection?", "centre", "centre_operational", "compliance", "document"),
    ("B53", "B8", "मंजूर जिल्हे किंवा तालुक्यांमध्ये विद्यार्थ्यांचे मोबिलायझेशन करण्यात आले आहे का?", "Has candidate mobilisation been carried out in the approved districts or talukas?", "centre", "always", "compliance", "document"),
    ("B54", "B8", "पात्र विद्यार्थ्यांची निवड व प्रवेश निर्धारित नियमांनुसार करण्यात आला आहे का?", "Have eligible candidates been selected and admitted as per the prescribed rules?", "batch", "admission", "candidate", "document"),
    ("B55", "B8", "प्रशिक्षण केंद्र आवश्यक SMART निकषांनुसार आहे का?", "Does the training centre meet the required SMART criteria?", "centre", "always", "compliance", "document"),
    ("B56", "B8", "पायाभूत सुविधा, प्रशिक्षक आणि प्रशिक्षण संबंधित QP-NOS नुसार आहेत का?", "Are infrastructure, trainers and training as per the related QP-NOS?", "batch", "always", "compliance", "document"),
    ("B57", "B8", "विद्यार्थ्यांचे लागू मूल्यांकन व प्रमाणपत्र प्रक्रिया पूर्ण करण्यात आली आहे का?", "Has the applicable assessment and certification process of candidates been completed?", "batch", "assessment", "compliance", "document"),
    ("B58", "B8", "निर्धारित कालावधीत लागू रोजगाराचे उद्दिष्ट पूर्ण करण्यात आले आहे का?", "Has the applicable employment target been achieved within the prescribed period?", "batch", "placement", "compliance", "document"),
    ("B59", "B8", "रोजगार मिळालेल्या विद्यार्थ्यांचे नियमित ट्रॅकिंग केले जाते का?", "Are placed candidates tracked regularly?", "batch", "placement", "compliance", "document"),
    ("B60", "B8", "विद्यार्थ्यांच्या रोजगारातील सातत्याची पडताळणी व आवश्यक सहाय्य केले जाते का?", "Is continuity of candidate employment verified and the required support provided?", "batch", "post_placement", "compliance", "document"),
    ("B61", "B8", "आवश्यक MIS अहवाल निर्धारित वेळेत सादर केले जातात का?", "Are the required MIS reports submitted within the prescribed time?", "centre", "centre_operational", "compliance", "document"),
    ("B62", "B9", "प्रत्येक पात्र विद्यार्थ्यासाठी निर्धारित तपशीलानुसार टॅबलेट उपलब्ध आहे का?", "Is a tablet available for every eligible candidate as per the prescribed specification?", "batch", "training_started", "candidate", "document"),
    ("B63", "B9", "टॅबलेटमध्ये आवश्यक प्रशिक्षण साहित्य उपलब्ध आहे का?", "Is the required training material available on the tablet?", "batch", "training_started", "compliance", "document"),
    ("B64", "B9", "विद्यार्थ्यांना निर्धारित नियमांनुसार गणवेश वितरित करण्यात आले आहेत का?", "Have uniforms been distributed to candidates as per the prescribed rules?", "batch", "training_started", "candidate", "document"),
    ("B65", "B9", "पात्र निवासी विद्यार्थ्यांना भोजन आणि निवासाची सुविधा दिली जाते का?", "Are food and residential facilities provided to eligible residential candidates?", "batch", "residential", "compliance", "document"),
    ("B66", "B9", "लागू प्रवास सहाय्य आणि विम्याची आवश्यक पूर्तता करण्यात आली आहे का?", "Have the applicable travel support and insurance requirements been fulfilled?", "batch", "training_started", "candidate", "document"),
    ("B67", "B9", "अभ्यासक्रमानुसार विद्यार्थ्यांना आवश्यक On-the-Job Training ची संधी दिली आहे का?", "Have candidates been given the required On-the-Job Training opportunity as per the curriculum?", "batch", "ojt", "compliance", "document"),
    ("B68", "B9", "विद्यार्थ्यांना रोजगारक्षमतेचे आवश्यक प्रशिक्षण दिले जाते का?", "Are candidates given the required employability training?", "batch", "training_started", "compliance", "document"),
    ("B69", "B9", "विद्यार्थ्यांचे आवश्यक अंतर्गत मूल्यांकन नियमितपणे केले जाते का?", "Is the required internal assessment of candidates carried out regularly?", "batch", "training_started", "compliance", "document"),
    ("B70", "B9", "मूल्यांकनाचे प्रश्न, विद्यार्थ्यांची उत्तरे व मिळालेले गुण निर्धारित प्रणालीमध्ये उपलब्ध आहेत का?", "Are assessment questions, candidate answers and marks available in the prescribed system?", "batch", "assessment", "compliance", "document"),
    ("B71", "B9", "लागू बाह्य मूल्यांकन मान्यताप्राप्त संस्थेमार्फत पूर्ण करण्यात आले आहे का?", "Has the applicable external assessment been completed through a recognised institution?", "batch", "assessment", "compliance", "document"),
    ("B72", "B9", "प्रमाणपत्र वितरणाचे लागू निर्धारित उद्दिष्ट पूर्ण करण्यात आले आहे का?", "Has the applicable prescribed target for certificate distribution been achieved?", "batch", "assessment", "compliance", "document"),
    ("D01", "B10", "मागील निरीक्षणातील आवश्यक सूचनांची पूर्तता करण्यात आली आहे का?", "Have the required instructions from the previous inspection been complied with?", "centre", "previous_inspection", "compliance", "document"),
    ("D02", "B10", "पूर्वतपासणीमध्ये आढळलेल्या त्रुटींची पूर्तता करण्यात आली आहे का?", "Have the deficiencies found during due diligence been rectified?", "centre", "always", "compliance", "document"),
    ("D03", "B10", "सेंटरमध्ये करण्यात आलेल्या बदलांची आवश्यक नोंद ठेवण्यात आली आहे का?", "Has the required record of changes made at the centre been maintained?", "centre", "always", "compliance", "document"),
    ("D04", "B10", "लागू असल्यास सेंटरची पुनर्पूर्वतपासणी करण्यात आली आहे का?", "If applicable, has re-due-diligence of the centre been carried out?", "centre", "always", "compliance", "document"),
    ("D05", "B10", "उपलब्ध पायाभूत सुविधा मंजूर Due Diligence अहवालानुसार आहेत का?", "Are the available infrastructure facilities as per the approved Due Diligence report?", "centre", "always", "compliance", "document"),
    ("D06", "B10", "उपकरणांमधील बिघाडाचा दैनंदिन अहवाल व आवश्यक सारांश उपलब्ध आहेत का?", "Are the daily equipment-breakdown report and the required summary available?", "centre", "centre_operational", "compliance", "document"),
    ("D07", "B11", "विद्यार्थ्याचा प्रवेश अर्ज उपलब्ध व पडताळलेला आहे का?", "Is the candidate admission form available and verified?", "candidate", "admission", "candidate", "document"),
    ("D08", "B11", "विद्यार्थ्याचा फोटो ओळखपुरावा उपलब्ध आहे का?", "Is the candidate photo identity proof available?", "candidate", "admission", "candidate", "document"),
    ("D09", "B11", "विद्यार्थ्याचा वयाचा आवश्यक पुरावा उपलब्ध आहे का?", "Is the required proof of the candidate's age available?", "candidate", "admission", "candidate", "document"),
    ("D10", "B11", "विद्यार्थ्याची आवश्यक आधार पडताळणी झाली आहे का?", "Has the required Aadhaar verification of the candidate been completed?", "candidate", "admission", "candidate", "document"),
    ("D11", "B11", "विद्यार्थ्याच्या पात्रतेचा आवश्यक पुरावा उपलब्ध आहे का?", "Is the required proof of the candidate's eligibility available?", "candidate", "admission", "candidate", "document"),
    ("D12", "B11", "लागू असल्यास विद्यार्थ्याचे SC/ST प्रमाणपत्र उपलब्ध आहे का?", "If applicable, is the candidate's SC/ST certificate available?", "candidate", "admission", "candidate", "document"),
    ("D13", "B11", "लागू असल्यास विद्यार्थ्याचे अल्पसंख्याक प्रमाणपत्र उपलब्ध आहे का?", "If applicable, is the candidate's minority certificate available?", "candidate", "admission", "candidate", "document"),
    ("D14", "B11", "लागू असल्यास विद्यार्थ्याचे दिव्यांग प्रमाणपत्र उपलब्ध आहे का?", "If applicable, is the candidate's disability certificate available?", "candidate", "admission", "candidate", "document"),
    ("D15", "B11", "लागू असल्यास पालकांचे संमतीपत्र उपलब्ध आहे का?", "If applicable, is the parent consent letter available?", "candidate", "admission", "candidate", "document"),
    ("D16", "B11", "विद्यार्थ्याच्या आवश्यक विम्याची माहिती पडताळण्यात आली आहे का?", "Has the required insurance information of the candidate been verified?", "candidate", "training_started", "candidate", "document"),
    ("D17", "B11", "विद्यार्थ्याची AEBAS उपस्थिती प्रणालीमध्ये आवश्यक नोंदणी झाली आहे का?", "Has the candidate been registered as required in the AEBAS attendance system?", "candidate", "training_started", "candidate", "document"),
    ("D18", "B11", "विद्यार्थ्याचा कामगिरी मूल्यांकन आराखडा उपलब्ध आहे का?", "Is the candidate performance assessment plan available?", "candidate", "training_started", "candidate", "document"),
    ("D19", "B12", "बॅच फ्रीझिंगची आवश्यक कागदपत्रे उपलब्ध आहेत का?", "Are the required batch-freezing documents available?", "batch", "training_started", "document", "document"),
    ("D20", "B12", "प्रशिक्षकांच्या उपस्थिती अहवालाची बायोमेट्रिक नोंदीसोबत पडताळणी झाली आहे का?", "Has the trainer attendance report been verified against biometric records?", "trainer", "training_started", "trainer", "document"),
    ("D21", "B12", "प्रशिक्षक अनुपलब्ध असल्यास आवश्यक पर्यायी प्रशिक्षकाची व्यवस्था करण्यात आली आहे का?", "If a trainer was unavailable, was the required alternate trainer arranged?", "batch", "training_started", "compliance", "document"),
    ("D22", "B12", "विद्यार्थ्यांच्या उपस्थिती अहवालाची बायोमेट्रिक नोंदीसोबत पडताळणी झाली आहे का?", "Has the candidate attendance report been verified against biometric records?", "batch", "training_started", "compliance", "document"),
    ("D23", "B12", "अपुरी उपस्थिती असलेल्या विद्यार्थ्यांचे आवश्यक समुपदेशन करण्यात आले आहे का?", "Has the required counselling been provided to candidates with inadequate attendance?", "batch", "training_started", "compliance", "document"),
    ("D24", "B12", "प्रशिक्षण निर्धारित Activity-cum-Lesson Plan नुसार दिले जाते का?", "Is training delivered as per the prescribed Activity-cum-Lesson Plan?", "batch", "training_started", "compliance", "document"),
    ("D25", "B12", "विद्यार्थ्यांना आवश्यक प्रशिक्षण किट, शिक्षण साहित्य आणि ओळखपत्र देण्यात आले आहे का?", "Have candidates been given the required training kit, learning material and identity card?", "batch", "training_started", "candidate", "document"),
    ("D26", "B12", "IT, इंग्रजी आणि Soft Skills चे आवश्यक प्रशिक्षण साहित्य उपलब्ध आहे का?", "Is the required training material for IT, English and Soft Skills available?", "batch", "training_started", "compliance", "document"),
    ("D27", "B12", "प्रॅक्टिकल प्रशिक्षणादरम्यान आवश्यक उपकरणांचा वापर केला जातो का?", "Is the required equipment used during practical training?", "batch", "training_started", "compliance", "photo"),
    ("D28", "B12", "प्रशिक्षणादरम्यान विद्यार्थ्यांचा सक्रिय सहभाग घेतला जातो का?", "Are candidates actively involved during training?", "batch", "training_started", "compliance", "photo"),
    ("D29", "B12", "अंतर्गत मूल्यांकनाची गुणवत्ता आणि संबंधित CCTV रेकॉर्डिंगची पडताळणी करण्यात आली आहे का?", "Have the quality of internal assessment and the related CCTV recording been verified?", "batch", "training_started", "compliance", "document"),
    ("D30", "B12", "विद्यार्थ्यांना करिअर मार्गदर्शन आणि नोकरीसाठी आवश्यक तयारीचे प्रशिक्षण दिले जाते का?", "Are candidates given career guidance and the required job-readiness training?", "batch", "training_started", "compliance", "document"),
    ("D31", "B13", "विद्यार्थ्यांना लागू नियमानुसार विनामूल्य प्रशिक्षण दिले जाते का?", "Are candidates given free training as per the applicable rules?", "batch", "admission", "compliance", "document"),
    ("D32", "B13", "विद्यार्थ्यांना आवश्यक प्रशिक्षण साहित्य विनामूल्य दिले जाते का?", "Are candidates given the required training material free of cost?", "batch", "training_started", "compliance", "document"),
    ("D33", "B13", "विद्यार्थ्यांना आवश्यक स्वागत किट वितरित करण्यात आली आहे का?", "Has the required welcome kit been distributed to candidates?", "batch", "training_started", "candidate", "document"),
    ("D34", "B13", "विद्यार्थ्यांच्या आवश्यक बँक खात्याची पडताळणी करण्यात आली आहे का?", "Has the required bank account of candidates been verified?", "candidate", "admission", "candidate", "document"),
    ("D35", "B13", "विद्यार्थ्यांना लागू भोजन आणि प्रवास सुविधा किंवा सहाय्य दिले जाते का?", "Are candidates given the applicable food and travel facilities or support?", "batch", "training_started", "compliance", "document"),
    ("D36", "B13", "On-the-Job Training च्या रुजू होण्याची व पूर्णत्वाची आवश्यक कागदपत्रे उपलब्ध आहेत का?", "Are the required joining and completion documents for On-the-Job Training available?", "batch", "ojt", "document", "document"),
    ("D37", "B13", "विद्यार्थ्यांना लागू OJT भत्ता किंवा इतर आवश्यक लाभ दिले आहेत का?", "Have candidates been given the applicable OJT stipend or other required benefits?", "batch", "ojt", "compliance", "document"),
    ("D38", "B13", "विद्यार्थ्यांच्या तक्रारींचे योग्य प्रकारे निराकरण केले जाते का?", "Are candidate grievances resolved properly?", "batch", "always", "compliance", "document"),
    ("D39", "B14", "मुलांसाठी आणि मुलींसाठी निर्धारित नियमानुसार स्वतंत्र वसतिगृहाची व्यवस्था आहे का?", "Is separate hostel accommodation arranged for boys and girls as per the prescribed rules?", "centre", "residential", "compliance", "photo"),
    ("D40", "B14", "वसतिगृहाची क्षमता आणि उपलब्ध निवास क्षेत्र मंजूर निकषांनुसार आहे का?", "Are hostel capacity and available residential area as per the approved criteria?", "centre", "residential", "capacity", "document"),
    ("D41", "B14", "प्रत्येक निवासी विद्यार्थ्यासाठी आवश्यक स्वतंत्र पलंग, गादी आणि चादर उपलब्ध आहेत का?", "Are the required separate bed, mattress and bedsheet available for every residential candidate?", "centre", "residential", "quantity", "photo"),
    ("D42", "B14", "विद्यार्थ्यांच्या वैयक्तिक सामानासाठी कुलूप लावता येणारी स्वतंत्र व्यवस्था आहे का?", "Is a lockable separate arrangement available for candidates' personal belongings?", "centre", "residential", "compliance", "photo"),
    ("D43", "B14", "वसतिगृहामध्ये आवश्यक नामफलक व संपर्क माहिती उपलब्ध आहे का?", "Are the required name board and contact information available in the hostel?", "centre", "residential", "compliance", "photo"),
    ("D44", "B14", "वसतिगृहातील विद्यार्थ्यांची आवश्यक बायोमेट्रिक उपस्थिती घेतली जाते का?", "Is the required biometric attendance of hostel candidates recorded?", "centre", "residential", "compliance", "document"),
    ("D45", "B14", "मुलांसाठी आणि मुलींसाठी लागू नियमानुसार वसतिगृह अधीक्षक उपलब्ध आहेत का?", "Are hostel wardens available for boys and girls as per the applicable rules?", "centre", "residential", "compliance", "document"),
    ("D46", "B14", "वसतिगृह अधीक्षकांची आवश्यक पोलीस पडताळणी झाली आहे का?", "Has the required police verification of hostel wardens been completed?", "centre", "residential", "compliance", "document"),
    ("D47", "B14", "आवश्यक सुरक्षा कर्मचारी उपलब्ध आहेत का?", "Are the required security personnel available?", "centre", "residential", "compliance", "document"),
    ("D48", "B14", "वसतिगृहामध्ये आवश्यक स्वच्छतागृहे आणि स्नानगृहे उपलब्ध आहेत का?", "Are the required toilets and bathrooms available in the hostel?", "centre", "residential", "quantity", "photo"),
    ("D49", "B14", "स्वच्छ पिण्याचे पाणी उपलब्ध असून पाण्याच्या टाक्यांची निर्धारित वेळेनुसार स्वच्छता केली जाते का?", "Is clean drinking water available and are water tanks cleaned at the prescribed intervals?", "centre", "residential", "compliance", "document"),
    ("D50", "B14", "वसतिगृहामध्ये आवश्यक स्वच्छता राखली जाते का?", "Is the required cleanliness maintained in the hostel?", "centre", "residential", "compliance", "photo"),
    ("D51", "B14", "वसतिगृहामध्ये आवश्यक अग्निसुरक्षा व पर्यायी वीजपुरवठ्याची सुविधा उपलब्ध आहे का?", "Are the required fire safety and backup power facilities available in the hostel?", "centre", "residential", "compliance", "photo"),
    ("D52", "B14", "आवश्यक डॉक्टरांची सुविधा व विद्यार्थ्यांच्या आरोग्य तपासणीची नोंद उपलब्ध आहे का?", "Are the required doctor facility and candidate health-check records available?", "centre", "residential", "compliance", "document"),
    ("D53", "B14", "विद्यार्थ्यांसाठी आवश्यक मनोरंजन व इनडोअर खेळांची सुविधा उपलब्ध आहे का?", "Are the required recreation and indoor-game facilities available for candidates?", "centre", "residential", "compliance", "photo"),
    ("D54", "B14", "लागू असल्यास विद्यार्थ्यांच्या वाहतुकीची आवश्यक व्यवस्था करण्यात आली आहे का?", "If applicable, has the required transport arrangement for candidates been made?", "centre", "residential", "compliance", "document"),
    ("D55", "B15", "विद्यार्थ्यांना निर्धारित मेनूनुसार भोजन दिले जाते का?", "Are candidates served food as per the prescribed menu?", "centre", "residential", "compliance", "document"),
    ("D56", "B15", "विद्यार्थ्यांना दिल्या जाणाऱ्या भोजनाची गुणवत्ता निर्धारित निकषांनुसार आहे का?", "Is the quality of food served to candidates as per the prescribed criteria?", "centre", "residential", "compliance", "photo"),
    ("D57", "B15", "स्वयंपाकघरामध्ये आवश्यक स्वच्छता राखली जाते का?", "Is the required cleanliness maintained in the kitchen?", "centre", "residential", "compliance", "photo"),
    ("D58", "B15", "विद्यार्थ्यांसाठी आवश्यक भोजनगृहाची जागा उपलब्ध आहे का?", "Is the required dining space available for candidates?", "centre", "residential", "compliance", "photo"),
    ("D59", "B15", "लागू असल्यास भोजन समिती स्थापन करण्यात आली आहे का?", "If applicable, has a food committee been constituted?", "centre", "residential", "compliance", "document"),
    ("D60", "B15", "भोजनासंबंधी विद्यार्थ्यांच्या तक्रारींची नोंद व निराकरण करण्यात येते का?", "Are candidate complaints related to food recorded and resolved?", "centre", "residential", "compliance", "document"),
]

DOCUMENTS = [
    ("DOC01", "प्रशिक्षण केंद्राचा पूर्वतपासणी अहवाल", "Training Centre Due Diligence", "SF 4.2O"),
    ("DOC02", "निवासी सुविधांचा पूर्वतपासणी अहवाल", "Residential Due Diligence", "SF 4.2P"),
    ("DOC03", "कर्मचारी माहिती सारांश", "Staff Information Summary", "SF 4.2U"),
    ("DOC04", "प्रशिक्षकांची माहिती", "Trainer Information", "SF 4.2V"),
    ("DOC05", "विद्यार्थ्याची वैयक्तिक कागदपत्रे", "Candidate Dossier", "SF 4.2X"),
    ("DOC06", "पालकांचे संमतीपत्र", "Parent Consent Letter", "SF 4.2Y"),
    ("DOC07", "विद्यार्थ्यांची उपस्थिती नोंद", "Candidate Attendance Record", "SF 4.2Z"),
    ("DOC08", "प्रशिक्षकांची उपस्थिती नोंद", "Trainer Attendance Record", "SF 4.2AA"),
    ("DOC09", "प्रशिक्षण उपकरणांची यादी", "Training Equipment List", "SF 4.2AF"),
    ("DOC10", "वसतिगृह उपकरणांची यादी", "Hostel Equipment List", "SF 4.2AG"),
    ("DOC11", "CCTV संबंधित निर्धारित प्रक्रिया", "Prescribed CCTV Process", "SF 4.2AH"),
    ("DOC12", "बॅच फ्रीझिंग सारांश", "Batch Freezing Summary", "SF 4.3B"),
    ("DOC13", "बॅचमधील अंतिम विद्यार्थ्यांची यादी", "Final Candidate List of the Batch", "SF 4.3D"),
    ("DOC14", "प्रशिक्षण सोडलेल्या विद्यार्थ्यांचे विश्लेषण", "Dropout Analysis", "SF 4.3G"),
    ("DOC15", "OJT प्रशिक्षण आराखडा", "OJT Training Plan", "SF 4.3H"),
    ("DOC16", "कामगिरी मूल्यांकन आराखडा", "Performance Assessment Plan", "SF 4.3N"),
    ("DOC17", "टॅबलेट वितरण नोंद", "Tablet Distribution Record", "SF 4.5A"),
    ("DOC18", "OJT प्रमाणपत्रे", "OJT Certificates", "SF 4.6B / SF 4.6C"),
    ("DOC19", "दैनंदिन उपकरण बिघाड अहवाल", "Daily Equipment Breakdown Report", "SF 5.1A"),
    ("DOC20", "सेंटर स्थितीचा सारांश", "Centre Status Summary", "SF 5.1B"),
    ("DOC21", "स्वच्छता तपासणी यादी", "Cleanliness Checklist", "SF 5.1C"),
    ("DOC22", "विद्यार्थ्यांच्या आरोग्य निकषांची नोंद", "Candidate Health Criteria Record", "SF 5.1D"),
    ("DOC23", "प्रशिक्षण केंद्र निरीक्षण अहवाल", "Training Centre Inspection Report", "SF 5.2A"),
]


def source_for(code: str, section: str) -> dict:
    draft = code.startswith("D")
    eoi = section == "B8"
    if draft:
        status = "draft_sop_confirmation_pending"
        document = "Available proposed detailed SOP"
        url = "https://cdnbbsr.s3waas.gov.in/s3e9412ee564384b987d086df32d4ce6b7/uploads/2025/06/20250625108042813.pdf"
        notification = None
        notification_date = None
        enabled = False
    elif eoi:
        status = "verified_maharashtra_direction"
        document = "Maharashtra EOI EOI/DDUGKY/2025-26/01"
        url = "https://mis.ddugkymaharashtra.in/PublicPortal/Notification"
        notification = "EOI/DDUGKY/2025-26/01"
        notification_date = "2025-07-07"
        enabled = True
    else:
        status = "verified_approved_guideline"
        document = "DDU-GKY 2.0 Guidelines"
        url = "https://www.kaushal.rural.gov.in/assets/files/Deen%20Dayal%20Upadhyaya%20Grameen%20Kaushal%20Yojana.pdf"
        notification = "MoRD Notification No. 02/2025"
        notification_date = "2025-05-05"
        enabled = True
    return {
        "source_status": status,
        "source_document": document,
        "source_url": url,
        "notification_number": notification,
        "notification_date": notification_date,
        "enabled": enabled,
        "verification_status": "pending_activation" if draft else "source_recorded",
    }


def main() -> None:
    section_map = {row[0]: row for row in SECTIONS}
    parameters = []
    for index, (code, section, mr, en, scope, applicability, answer_type, evidence) in enumerate(QUESTIONS, start=1):
        meta = section_map[section]
        source = source_for(code, section)
        parameters.append({
            "code": code,
            "sort_order": index,
            "section_code": section,
            "section_name_mr": meta[1],
            "section_name_en": meta[2],
            "question_mr": mr,
            "question_en": en,
            "scope": scope,
            "applicability_rule": applicability,
            "answer_type": answer_type,
            "evidence_requirement": evidence,
            "source_clause": meta[3],
            "effective_date": "2025-04-01" if not code.startswith("D") else None,
            "required_quantity": None,
            "due_date_rule": applicability,
            **source,
        })
    documents = []
    for index, (code, mr, en, sf) in enumerate(DOCUMENTS, start=1):
        documents.append({
            "code": code,
            "sort_order": index,
            "label_mr": f"{mr} – {sf}",
            "label_en": f"{en} – {sf}",
            "name_mr": mr,
            "name_en": en,
            "sf_reference": sf,
            "source_status": "draft_sop_confirmation_pending",
        })
    payload = {
        "checklist": "B",
        "full_name": "DDU-GKY 2.0 Maharashtra Compliance Inspection",
        "version": "B-1.0",
        "default_language": "mr",
        "sections": [
            {
                "code": code,
                "name_mr": name_mr,
                "name_en": name_en,
                "source_clause": clause,
                "default_scope": scope,
            }
            for code, name_mr, name_en, clause, scope in SECTIONS
        ],
        "parameters": parameters,
        "documents": documents,
        "answers": [
            {"code": "compliant", "label_en": "Compliant", "label_mr": "नियमानुसार आहे"},
            {"code": "non_compliant", "label_en": "Non-Compliant", "label_mr": "नियमानुसार नाही"},
            {"code": "not_applicable", "label_en": "Not Applicable", "label_mr": "लागू नाही"},
            {"code": "not_yet_due", "label_en": "Not Yet Due", "label_mr": "निर्धारित वेळ अद्याप आलेली नाही"},
            {"code": "not_verified", "label_en": "Not Verified", "label_mr": "पडताळणी बाकी आहे"},
        ],
    }
    assert len(parameters) == 132, len(parameters)
    assert len(documents) == 23
    assert sum(1 for p in parameters if p["code"].startswith("B")) == 72
    assert sum(1 for p in parameters if p["code"].startswith("D")) == 60
    out = Path(__file__).resolve().parents[1] / "resources" / "inspection" / "checklist_b_master.json"
    out.parent.mkdir(parents=True, exist_ok=True)
    out.write_text(json.dumps(payload, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"wrote {out} parameters={len(parameters)} documents={len(documents)}")


if __name__ == "__main__":
    main()
