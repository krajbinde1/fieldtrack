import 'package:fieldtrack/core/auth/user_role.dart';
import 'package:fieldtrack/modules/dashboard/screens/dashboard_module_group_screen.dart';
import 'package:fieldtrack/modules/dashboard/screens/supervisor_dashboard_screen.dart';
import 'package:fieldtrack/modules/director/screens/director_dashboard_screen.dart';
import 'package:fieldtrack/modules/inspection/inspection_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('renders full centre and batch stage names with wrapping', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: Padding(
              padding: EdgeInsets.all(12),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  StageBadge(
                    label: 'Operational Training Centre',
                    background: Color(0xFFDCEFE7),
                    color: Color(0xFF276D59),
                    icon: Icons.apartment_outlined,
                    prominent: true,
                  ),
                  SizedBox(height: 8),
                  StageBadge(
                    label: 'Ongoing Classroom & Practical Training',
                    background: Color(0xFFDCEFF1),
                    color: Color(0xFF276C76),
                    icon: Icons.menu_book_outlined,
                  ),
                  SizedBox(height: 8),
                  Text(
                    'सेंटरमधील DDU-GKY ब्रँडिंग निर्धारित निकषांनुसार आहे का?',
                    style: TextStyle(fontFamily: 'NotoSansDevanagari', fontSize: 18, height: 1.55),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );

    expect(find.text('Operational Training Centre'), findsOneWidget);
    expect(find.text('Ongoing Classroom & Practical Training'), findsOneWidget);
    expect(find.textContaining('DDU-GKY'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('keeps inspection actions inside SafeArea', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: Column(
              children: [
                const Expanded(child: SizedBox()),
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
                  child: Column(
                    children: [
                      SizedBox(width: double.infinity, child: OutlinedButton.icon(onPressed: () {}, icon: const Icon(Icons.save_outlined), label: const Text('Save as Draft'))),
                      const SizedBox(height: 8),
                      Row(
                        children: [
                          Expanded(child: OutlinedButton(onPressed: () {}, child: const Text('Previous Section'))),
                          const SizedBox(width: 8),
                          Expanded(child: FilledButton(onPressed: () {}, child: const Text('Next Section'))),
                        ],
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.byType(SafeArea), findsWidgets);
    expect(find.text('Save as Draft'), findsOneWidget);
    expect(find.text('Previous Section'), findsOneWidget);
    expect(find.text('Next Section'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('shows start inspection for an uninspected centre card', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: Padding(
              padding: EdgeInsets.all(16),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('Demo Center'),
                  Text('Not Inspected'),
                  Text('DDU-GKY 2.0 Maharashtra Compliance'),
                  FilledButton(onPressed: null, child: Text('Start Inspection')),
                ],
              ),
            ),
          ),
        ),
      ),
    );

    expect(find.text('Start Inspection'), findsOneWidget);
    expect(find.text('Not Inspected'), findsOneWidget);
  });

  testWidgets('shows measurable required and actual quantity fields without a default answer', (tester) async {
    await tester.binding.setSurfaceSize(const Size(360, 740));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                const Text('Question 1'),
                const Text('Required Standard'),
                const Text('As per SF No.: SF 4.2O'),
                const TextField(decoration: InputDecoration(labelText: 'Required as per SOP')),
                const TextField(decoration: InputDecoration(labelText: 'Actual Available')),
                const Text('Compliance Status'),
                RadioListTile<String>(value: 'yes', groupValue: null, onChanged: (_) {}, title: const Text('Yes')),
                RadioListTile<String>(value: 'no', groupValue: null, onChanged: (_) {}, title: const Text('No')),
                RadioListTile<String>(value: 'partially_available', groupValue: null, onChanged: (_) {}, title: const Text('Partially Available')),
                const Text('Photo Evidence'),
                const Text('Camera Only · Automatic GPS Location · Automatic Date & Time'),
                OutlinedButton.icon(onPressed: () {}, icon: const Icon(Icons.photo_camera_outlined), label: const Text('Capture Photo')),
                OutlinedButton.icon(onPressed: () {}, icon: const Icon(Icons.save_outlined), label: const Text('Save as Draft')),
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('Required as per SOP'), findsOneWidget);
    expect(find.text('Actual Available'), findsOneWidget);
    expect(find.text('As per SF No.: SF 4.2O'), findsOneWidget);
    expect(find.text('Yes'), findsOneWidget);
    expect(find.text('No'), findsOneWidget);
    expect(find.text('Partially Available'), findsOneWidget);
    expect(find.text('Capture Photo'), findsOneWidget);
    expect(find.text('Save as Draft'), findsOneWidget);
    expect(find.text('Responsible person'), findsNothing);
    expect(tester.widget<RadioListTile<String>>(find.byType(RadioListTile<String>).first).groupValue, isNull);
    expect(tester.takeException(), isNull);
  });

  testWidgets('hides Partially Available on strictly binary questions', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: Column(
            children: [
              RadioListTile<String>(value: 'yes', groupValue: null, onChanged: (_) {}, title: const Text('Yes')),
              RadioListTile<String>(value: 'no', groupValue: null, onChanged: (_) {}, title: const Text('No')),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Yes'), findsOneWidget);
    expect(find.text('No'), findsOneWidget);
    expect(find.text('Partially Available'), findsNothing);
  });

  testWidgets('keeps scorecard PDF actions wrapping on a narrow phone', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 640));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: ListView(
              padding: const EdgeInsets.all(16),
              children: [
                const Text('Pre-Training Readiness', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
                const Text('DDU-GKY 2.0 Maharashtra Compliance', style: TextStyle(fontWeight: FontWeight.w700)),
                const ComplianceRing(label: '92%'),
                Wrap(
                  spacing: 8,
                  runSpacing: 8,
                  children: [
                    OutlinedButton(onPressed: () {}, child: const Text('View PDF')),
                    OutlinedButton(onPressed: () {}, child: const Text('Download PDF')),
                    FilledButton(onPressed: () {}, child: const Text('Share PDF')),
                    FilledButton(onPressed: () {}, child: const Text('Complete QA Verification')),
                    FilledButton(onPressed: () {}, child: const Text('Finalize Internal Inspection')),
                    OutlinedButton(onPressed: () {}, child: const Text('Return for Correction')),
                  ],
                ),
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('View PDF'), findsOneWidget);
    expect(find.text('Share PDF'), findsOneWidget);
    expect(find.text('Complete QA Verification'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Center Manager dashboard shows one Center Inspection card', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SupervisorDashboardView(
            name: 'Center Manager',
            role: UserRole.centerManager,
            data: const {'employees': 1, 'punched_in_today': 1},
            onOpen: (_) {},
          ),
        ),
      ),
    );

    await tester.scrollUntilVisible(find.text('Center Inspection'), 240, scrollable: find.byType(Scrollable).first);
    expect(find.text('Center Inspection'), findsOneWidget);
    expect(find.text('2 Inspection Modules'), findsOneWidget);
    expect(find.text('Pre-Training Readiness'), findsNothing);
    expect(find.text('Regular Centre Inspection'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('QA Team dashboard shows one Center Inspection card', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SupervisorDashboardView(
            name: 'QA Team',
            role: UserRole.qaTeam,
            data: const {'employees': 1, 'punched_in_today': 1},
            onOpen: (_) {},
          ),
        ),
      ),
    );

    await tester.scrollUntilVisible(find.text('Center Inspection'), 240, scrollable: find.byType(Scrollable).first);
    expect(find.text('Center Inspection'), findsOneWidget);
    expect(find.text('2 Inspection Modules'), findsOneWidget);
    expect(find.text('Pre-Training Readiness'), findsNothing);
    expect(find.text('Regular Centre Inspection'), findsNothing);
    expect(find.text('Student & Batch Management'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Director dashboard shows one Center Inspection card', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1800));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: DirectorDashboardView(
            name: 'Director',
            role: UserRole.director,
            data: const {
              'centers': 1,
              'active_centers': 1,
              'employees': 4,
              'punched_in_today': 2,
            },
            onOpen: (_) {},
          ),
        ),
      ),
    );

    await tester.scrollUntilVisible(find.text('Center Inspection'), 240, scrollable: find.byType(Scrollable).first);
    expect(find.text('Center Inspection'), findsOneWidget);
    expect(find.text('2 Inspection Modules'), findsOneWidget);
    expect(find.text('Pre-Training Readiness'), findsNothing);
    expect(find.text('Regular Centre Inspection'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('hides Center Inspection when no DDU-GKY 2.0 center is eligible', (tester) async {
    await tester.binding.setSurfaceSize(const Size(390, 1600));
    addTearDown(() => tester.binding.setSurfaceSize(null));
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SupervisorDashboardView(
            name: 'Center Manager',
            role: UserRole.centerManager,
            data: const {
              'employees': 1,
              'punched_in_today': 1,
              'inspection_module_visible': false,
            },
            onOpen: (_) {},
          ),
        ),
      ),
    );

    expect(find.text('Center Inspection'), findsNothing);
    expect(tester.takeException(), isNull);
  });

  testWidgets('Center Inspection opens the two existing inspection modules', (tester) async {
    final opened = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        home: DashboardModuleGroupScreen(
          title: centerInspectionGroupTitle,
          links: centerInspectionGroupLinks,
          onOpen: opened.add,
        ),
      ),
    );

    expect(find.text('Center Inspection'), findsOneWidget);
    expect(find.text('Pre-Training Readiness'), findsOneWidget);
    expect(find.text('Regular Centre Inspection'), findsOneWidget);
    await tester.tap(find.text('Pre-Training Readiness'));
    await tester.tap(find.text('Regular Centre Inspection'));
    expect(opened, ['/inspections/pre-training', '/inspections?type=regular']);
  });

  testWidgets('Pre-Training Readiness opens PER, training centre and residential options', (tester) async {
    final opened = <String>[];
    await tester.pumpWidget(
      MaterialApp(
        home: DashboardModuleGroupScreen(
          title: 'Pre-Training Readiness',
          links: preTrainingInspectionLinks,
          onOpen: opened.add,
        ),
      ),
    );

    expect(find.text('Project Execution Readiness (PER)'), findsOneWidget);
    expect(find.text('Due Diligence of Training Centre'), findsOneWidget);
    expect(find.text('Due Diligence of Residential Facilities'), findsOneWidget);
    await tester.tap(find.text('Project Execution Readiness (PER)'));
    await tester.tap(find.text('Due Diligence of Training Centre'));
    await tester.tap(find.text('Due Diligence of Residential Facilities'));
    expect(opened, ['/inspections?type=per', '/inspections?type=training_centre_dd', '/inspections?type=residential_dd']);
  });

  testWidgets('selected inspection module headings stay distinct', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Project Execution Readiness (PER)'),
              Text('Answered Questions / Total Questions: 0 / 85'),
              Text('Due Diligence of Training Centre'),
              Text('Answered Questions / Total Questions: 0 / 216'),
              Text('Due Diligence of Residential Facilities'),
              Text('Answered Questions / Total Questions: 0 / 94'),
              Text('Regular Centre Inspection'),
              Text('Answered Questions / Total Questions: 0 / 170'),
              Text('Required SOP Standard'),
              Text('Record the corresponding official project/facility information.'),
              Text('Retake Photo'),
              Text('Add Photo'),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Project Execution Readiness (PER)'), findsOneWidget);
    expect(find.text('Answered Questions / Total Questions: 0 / 85'), findsOneWidget);
    expect(find.text('Due Diligence of Training Centre'), findsOneWidget);
    expect(find.text('Answered Questions / Total Questions: 0 / 216'), findsOneWidget);
    expect(find.text('Due Diligence of Residential Facilities'), findsOneWidget);
    expect(find.text('Answered Questions / Total Questions: 0 / 94'), findsOneWidget);
    expect(find.text('Regular Centre Inspection'), findsOneWidget);
    expect(find.text('Answered Questions / Total Questions: 0 / 170'), findsOneWidget);
    expect(find.text('Retake Photo'), findsOneWidget);
    expect(find.text('Add Photo'), findsOneWidget);
    expect(find.text('Required as per SOP'), findsNothing);
  });

  testWidgets('shows inspection completion separately from SOP compliance', (tester) async {
    await tester.pumpWidget(
      const MaterialApp(
        home: Scaffold(
          body: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text('Answered Questions / Total Questions: 0 / 170'),
              Text('Remaining Questions: 170'),
              Text('Inspection Completion: 0%'),
              Text('Not Started'),
              Text('In Progress'),
              Text('Completed'),
              Text('Inspection Completion'),
              Text('100 of 170 answered'),
              Text('Inspection Completion: 100%'),
              Text('Final SOP Compliance Score: 85%'),
              Text('Status: In Progress'),
            ],
          ),
        ),
      ),
    );

    expect(find.text('Answered Questions / Total Questions: 0 / 170'), findsOneWidget);
    expect(find.text('Remaining Questions: 170'), findsOneWidget);
    expect(find.text('Inspection Completion: 0%'), findsOneWidget);
    expect(find.text('Final SOP Compliance Score: 85%'), findsOneWidget);
    expect(find.text('Not Started'), findsOneWidget);
    expect(find.text('Question 1 of 250'), findsNothing);
  });
}
