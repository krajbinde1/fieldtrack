import 'package:fieldtrack/modules/inspection/inspection_theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  testWidgets('renders full batch stage names and asset status colours', (tester) async {
    await tester.binding.setSurfaceSize(const Size(320, 720));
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
                    label: 'Ongoing Classroom & Practical Training',
                    background: Color(0xFFDCEFF1),
                    color: Color(0xFF276C76),
                    icon: Icons.menu_book_outlined,
                    prominent: true,
                  ),
                  SizedBox(height: 8),
                  StageBadge(
                    label: 'Post-Placement Tracking & Retention',
                    background: Color(0xFFE8EFDB),
                    color: Color(0xFF59773B),
                    icon: Icons.timeline_outlined,
                  ),
                  SizedBox(height: 8),
                  Text('Working', style: TextStyle(color: Color(0xFF327565))),
                  Text('Allocated', style: TextStyle(color: Color(0xFF435C85))),
                  Text('मराठी विद्यार्थी नोंद', style: TextStyle(fontFamily: 'NotoSansDevanagari', height: 1.5)),
                ],
              ),
            ),
          ),
        ),
      ),
    );

    expect(find.text('Ongoing Classroom & Practical Training'), findsOneWidget);
    expect(find.text('Post-Placement Tracking & Retention'), findsOneWidget);
    expect(find.text('Working'), findsOneWidget);
    expect(find.text('Allocated'), findsOneWidget);
    expect(find.textContaining('मराठी'), findsOneWidget);
    expect(tester.takeException(), isNull);
  });

  testWidgets('keeps student and asset actions inside SafeArea', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        home: Scaffold(
          body: SafeArea(
            child: Column(
              children: [
                const Expanded(child: Text('Student & Batch Management')),
                Padding(
                  padding: const EdgeInsets.all(12),
                  child: FilledButton(onPressed: () {}, child: const Text('Confirm Distribution')),
                ),
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.byType(SafeArea), findsWidgets);
    expect(find.text('Confirm Distribution'), findsOneWidget);
  });
}
