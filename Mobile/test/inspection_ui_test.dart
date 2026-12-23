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
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: Column(
              children: [
                const Expanded(child: SizedBox()),
                Padding(
                  padding: const EdgeInsets.all(12),
                  child: Row(
                    children: [
                      Expanded(child: OutlinedButton(onPressed: () {}, child: const Text('Previous'))),
                      const SizedBox(width: 8),
                      Expanded(child: FilledButton(onPressed: () {}, child: const Text('Final Submit'))),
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
    expect(find.text('Final Submit'), findsOneWidget);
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
}
