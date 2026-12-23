import 'package:flutter/material.dart';

class InspectionTheme {
  static const navy = Color(0xFF18374D);
  static const teal = Color(0xFF287D80);
  static const steel = Color(0xFF4D6580);
  static const ivory = Color(0xFFF7F8F5);
  static const slate = Color(0xFF64748B);

  static const answers = {
    'compliant': ('नियमानुसार आहे', Color(0xFFE5F3E9), Color(0xFF246B47)),
    'non_compliant': ('नियमानुसार नाही', Color(0xFFF8E5E5), Color(0xFFA63E3E)),
    'not_yet_due': ('निर्धारित वेळ अद्याप आलेली नाही', Color(0xFFFAEFD9), Color(0xFF956820)),
    'not_verified': ('पडताळणी बाकी आहे', Color(0xFFE8EDF3), Color(0xFF52657C)),
    'not_applicable': ('लागू नाही', Color(0xFFF0F1F3), Color(0xFF707780)),
  };

  static const centreStages = {
    'pre_opening_inspection': ('Pre-Opening Inspection', Color(0xFFEDE7F6), Color(0xFF6B508D), Icons.assignment_outlined),
    'newly_started_centre': ('Newly Started Centre', Color(0xFFE2ECFA), Color(0xFF365C91), Icons.flag_outlined),
    'operational_training_centre': ('Operational Training Centre', Color(0xFFDCEFE7), Color(0xFF276D59), Icons.apartment_outlined),
  };

  static const batchStages = {
    'admission_enrollment': ('Admission & Enrollment', Color(0xFFE5EBF5), Color(0xFF435C85), Icons.person_add_alt_1_outlined),
    'ongoing_classroom_practical': ('Ongoing Classroom & Practical Training', Color(0xFFDCEFF1), Color(0xFF276C76), Icons.menu_book_outlined),
    'on_the_job_training': ('On-the-Job Training', Color(0xFFF9ECD9), Color(0xFF99651F), Icons.work_outline),
    'assessment_certification': ('Assessment & Certification', Color(0xFFEDE5F5), Color(0xFF70518E), Icons.workspace_premium_outlined),
    'placement_employment_verification': ('Placement & Employment Verification', Color(0xFFDCEEE7), Color(0xFF327565), Icons.verified_outlined),
    'post_placement_tracking_retention': ('Post-Placement Tracking & Retention', Color(0xFFE8EFDB), Color(0xFF59773B), Icons.timeline_outlined),
    'batch_completed': ('Batch Completed', Color(0xFFE8EDF0), Color(0xFF566773), Icons.flag_outlined),
  };
}

class ComplianceRing extends StatelessWidget {
  const ComplianceRing({super.key, required this.label});

  final String label;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: 64,
      height: 64,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        shape: BoxShape.circle,
        border: Border.all(color: InspectionTheme.teal, width: 6),
        color: Colors.white,
      ),
      child: Text(label, style: const TextStyle(fontWeight: FontWeight.w700, color: InspectionTheme.navy)),
    );
  }
}

class StageBadge extends StatelessWidget {
  const StageBadge({super.key, required this.label, required this.background, required this.color, required this.icon, this.prominent = false});

  final String label;
  final Color background;
  final Color color;
  final IconData icon;
  final bool prominent;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: EdgeInsets.symmetric(horizontal: prominent ? 12 : 8, vertical: prominent ? 8 : 6),
      decoration: BoxDecoration(color: background, borderRadius: BorderRadius.circular(999)),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: prominent ? 18 : 14, color: color),
          const SizedBox(width: 6),
          Flexible(
            child: Text(
              label,
              style: TextStyle(
                color: color,
                fontWeight: FontWeight.w700,
                fontSize: prominent ? 14 : 12,
                height: 1.3,
              ),
            ),
          ),
        ],
      ),
    );
  }
}
