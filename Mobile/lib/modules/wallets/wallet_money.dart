/// Indian currency display that keeps the two decimal places from the API string.
String formatInr(Object? raw) {
  var text = '${raw ?? '0'}'.trim();
  if (text.isEmpty) text = '0';
  final negative = text.startsWith('-');
  text = text.replaceFirst('-', '');
  final parts = text.split('.');
  var whole = parts.first.replaceAll(RegExp(r'[^0-9]'), '');
  if (whole.isEmpty) whole = '0';
  final fractionSource = parts.length > 1 ? parts[1].replaceAll(RegExp(r'[^0-9]'), '') : '';
  final fraction = fractionSource.padRight(2, '0').substring(0, 2);
  return '${negative ? '-' : ''}₹${_groupIndian(whole)}.$fraction';
}

double parseMoney(Object? raw) {
  final text = '${raw ?? '0'}'.replaceAll(',', '');
  return double.tryParse(text) ?? 0;
}

String _groupIndian(String digits) {
  if (digits.length <= 3) return digits;
  final tail = digits.substring(digits.length - 3);
  var head = digits.substring(0, digits.length - 3);
  final groups = <String>[];
  while (head.length > 2) {
    groups.insert(0, head.substring(head.length - 2));
    head = head.substring(0, head.length - 2);
  }
  if (head.isNotEmpty) groups.insert(0, head);
  return '${groups.join(',')},$tail';
}
