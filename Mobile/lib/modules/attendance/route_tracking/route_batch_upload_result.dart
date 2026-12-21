class RouteBatchUploadResult {
  const RouteBatchUploadResult({
    required this.inserted,
    required this.skipped,
    required this.rejected,
    required this.acceptedLocalUuids,
    required this.rejectedLocalUuids,
  });

  final int inserted;
  final int skipped;
  final int rejected;
  final List<String> acceptedLocalUuids;
  final List<String> rejectedLocalUuids;

  factory RouteBatchUploadResult.fromJson(Map<String, dynamic> json) {
    List<String> strings(dynamic value) {
      if (value is! List) return const [];
      return value.map((item) => item.toString()).where((s) => s.isNotEmpty).toList();
    }

    return RouteBatchUploadResult(
      inserted: int.tryParse('${json['inserted'] ?? 0}') ?? 0,
      skipped: int.tryParse('${json['skipped'] ?? 0}') ?? 0,
      rejected: int.tryParse('${json['rejected'] ?? 0}') ?? 0,
      acceptedLocalUuids: strings(json['accepted_local_uuids']),
      rejectedLocalUuids: strings(json['rejected_local_uuids']),
    );
  }
}