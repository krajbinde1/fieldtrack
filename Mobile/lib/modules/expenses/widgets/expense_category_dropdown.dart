import 'package:flutter/material.dart';

class ExpenseCategoryOption {
  const ExpenseCategoryOption({required this.code, required this.label});

  final String code;
  final String label;
}

List<ExpenseCategoryOption> uniqueExpenseCategories(Iterable<Map<String, dynamic>> rows) {
  final seen = <String>{};
  final options = <ExpenseCategoryOption>[];
  for (final row in rows) {
    final code = '${row['code'] ?? ''}'.trim();
    final label = '${row['label'] ?? ''}'.trim();
    if (code.isEmpty || label.isEmpty || !seen.add(code)) {
      continue;
    }
    options.add(ExpenseCategoryOption(code: code, label: label));
  }
  return options;
}

String? selectedExpenseCategory(String? current, List<ExpenseCategoryOption> options) {
  final value = current?.trim() ?? '';
  if (value.isEmpty) return null;
  for (final option in options) {
    if (option.code == value) return value;
  }
  return null;
}

class ExpenseCategoryDropdown extends StatelessWidget {
  const ExpenseCategoryDropdown({
    super.key,
    required this.categories,
    required this.value,
    required this.onChanged,
    this.loading = false,
    this.error,
    this.onRetry,
    this.decoration,
  });

  final List<ExpenseCategoryOption> categories;
  final String? value;
  final ValueChanged<String?> onChanged;
  final bool loading;
  final String? error;
  final VoidCallback? onRetry;
  final InputDecoration? decoration;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    if (loading) {
      return InputDecorator(
        decoration: decoration ?? const InputDecoration(labelText: 'Expense Category'),
        child: const Row(
          children: [
            SizedBox(width: 16, height: 16, child: CircularProgressIndicator(strokeWidth: 2)),
            SizedBox(width: 12),
            Expanded(child: Text('Loading categories…')),
          ],
        ),
      );
    }

    if (error != null && error!.trim().isNotEmpty) {
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          InputDecorator(
            decoration: (decoration ?? const InputDecoration(labelText: 'Expense Category')).copyWith(
              errorText: error,
            ),
            child: Text(
              'Categories could not be loaded.',
              style: TextStyle(color: scheme.onSurface),
            ),
          ),
          if (onRetry != null)
            TextButton.icon(
              onPressed: onRetry,
              icon: const Icon(Icons.refresh, size: 18),
              label: const Text('Retry'),
            ),
        ],
      );
    }

    if (categories.isEmpty) {
      return InputDecorator(
        decoration: decoration ?? const InputDecoration(labelText: 'Expense Category'),
        child: Text(
          'No categories are available for this expense type.',
          style: TextStyle(color: scheme.onSurfaceVariant),
        ),
      );
    }

    final selected = selectedExpenseCategory(value, categories);
    return DropdownButtonFormField<String>(
      key: ValueKey('expense-category-${categories.map((item) => item.code).join(',')}'),
      initialValue: selected,
      isExpanded: true,
      decoration: decoration ?? const InputDecoration(labelText: 'Expense Category'),
      hint: const Text('Select category'),
      dropdownColor: scheme.surface,
      style: TextStyle(color: scheme.onSurface),
      items: [
        for (final category in categories)
          DropdownMenuItem(
            value: category.code,
            child: Text(category.label, overflow: TextOverflow.ellipsis),
          ),
      ],
      onChanged: onChanged,
    );
  }
}
