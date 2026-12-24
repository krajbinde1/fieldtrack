import 'package:fieldtrack/core/design/app_theme.dart';
import 'package:fieldtrack/modules/expenses/widgets/expense_category_dropdown.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  const assetCategories = [
    ExpenseCategoryOption(code: 'furniture', label: 'Furniture'),
    ExpenseCategoryOption(code: 'computer_it_equipment', label: 'Computer and IT Equipment'),
  ];

  test('unique categories drop blanks and duplicate codes', () {
    final options = uniqueExpenseCategories([
      {'code': 'furniture', 'label': 'Furniture'},
      {'code': 'furniture', 'label': 'Furniture again'},
      {'code': '', 'label': 'Missing'},
      {'code': 'machinery', 'label': 'Machinery'},
    ]);

    expect(options.map((item) => item.code), ['furniture', 'machinery']);
  });

  test('incompatible office expenses selection is cleared for asset categories', () {
    expect(selectedExpenseCategory('office_expenses', assetCategories), isNull);
    expect(selectedExpenseCategory('furniture', assetCategories), 'furniture');
  });

  testWidgets('asset category dropdown opens, selects, and dismisses', (tester) async {
    String? selected = 'office_expenses';
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: StatefulBuilder(
            builder: (context, setState) {
              return ExpenseCategoryDropdown(
                categories: assetCategories,
                value: selected,
                onChanged: (value) => setState(() => selected = value),
              );
            },
          ),
        ),
      ),
    );

    expect(tester.takeException(), isNull);
    expect(find.text('Select category'), findsOneWidget);

    await tester.tap(find.byType(DropdownButtonFormField<String>));
    await tester.pumpAndSettle();
    expect(find.text('Furniture'), findsWidgets);
    expect(find.text('Computer and IT Equipment'), findsOneWidget);

    await tester.tap(find.text('Furniture').last);
    await tester.pumpAndSettle();
    expect(selected, 'furniture');
    expect(find.text('Furniture'), findsOneWidget);
  });

  testWidgets('empty category list shows a message instead of a blank overlay', (tester) async {
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.dark(),
        home: const Scaffold(
          body: ExpenseCategoryDropdown(
            categories: [],
            value: 'office_expenses',
            onChanged: _noop,
          ),
        ),
      ),
    );

    expect(find.text('No categories are available for this expense type.'), findsOneWidget);
    expect(find.byType(DropdownButtonFormField<String>), findsNothing);
  });

  testWidgets('category load failure shows retry', (tester) async {
    var retried = false;
    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light(),
        home: Scaffold(
          body: ExpenseCategoryDropdown(
            categories: const [],
            value: null,
            error: 'Network error',
            onRetry: () => retried = true,
            onChanged: _noop,
          ),
        ),
      ),
    );

    expect(find.text('Categories could not be loaded.'), findsOneWidget);
    await tester.tap(find.text('Retry'));
    expect(retried, isTrue);
  });
}

void _noop(String? value) {}
