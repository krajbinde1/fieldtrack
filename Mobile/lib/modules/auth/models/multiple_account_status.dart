class MultipleAccountStatus {
  const MultipleAccountStatus({
    this.enabled = false,
    this.canAdd = false,
    this.directorUserId,
    this.financeUserId,
  });

  final bool enabled;
  final bool canAdd;
  final int? directorUserId;
  final int? financeUserId;

  factory MultipleAccountStatus.fromJson(Object? raw) {
    if (raw is! Map) return const MultipleAccountStatus();
    final json = Map<String, dynamic>.from(raw);
    return MultipleAccountStatus(
      enabled: json['enabled'] == true,
      canAdd: json['can_add'] == true,
      directorUserId: _asInt(json['director_user_id']),
      financeUserId: _asInt(json['finance_user_id']),
    );
  }
}

int? _asInt(Object? value) {
  if (value == null) return null;
  if (value is int) return value;
  if (value is num) return value.toInt();
  return int.tryParse('$value');
}
