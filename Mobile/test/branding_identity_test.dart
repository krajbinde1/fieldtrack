import 'package:fieldtrack/core/brand/brand.dart';
import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/core/widgets/design/pg_brand.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('official SkillNexus ERP identity is configured', () {
    expect(Brand.productName, 'SkillNexus ERP');
    expect(Brand.tagline, 'Everything in One Ecosystem');
    expect(Brand.developer, 'Codevizor Technologies Pvt. Ltd.');
  });

  testWidgets('brand header shows the official logo, name and tagline', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: const Scaffold(
          body: Center(child: PgBrandHeader(markSize: 72)),
        ),
      ),
    );
    await tester.pump();

    expect(find.text(Brand.productName), findsOneWidget);
    expect(find.text(Brand.tagline), findsOneWidget);
    expect(find.byType(PgBrandMark), findsOneWidget);
    expect(find.byType(Image), findsOneWidget);
  });
}
