import 'dart:io';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../../core/api/api_client.dart';
import '../../../core/storage/session_store.dart';
import '../../../core/widgets/design/pg_scaffold.dart';
import '../../auth/providers/auth_controller.dart';

class CenterIncomeScreen extends StatefulWidget {
  const CenterIncomeScreen({
    super.key,
    required this.auth,
    required this.centerId,
  });

  final AuthController auth;
  final int centerId;

  @override
  State<CenterIncomeScreen> createState() => _CenterIncomeScreenState();
}

class _PendingIncomeFile {
  const _PendingIncomeFile({required this.path, required this.name});

  final String path;
  final String name;

  bool get isImage {
    final lower = name.toLowerCase();
    return lower.endsWith('.jpg') ||
        lower.endsWith('.jpeg') ||
        lower.endsWith('.png');
  }
}

class _CenterIncomeScreenState extends State<CenterIncomeScreen> {
  final _amount = TextEditingController();
  final _category = TextEditingController();
  final _reference = TextEditingController();
  final _description = TextEditingController();
  DateTime _date = DateTime.now();
  bool _saving = false;
  final List<_PendingIncomeFile> _attachments = [];
  late Future<List<Map<String, dynamic>>> _listFuture;

  Dio get _dio => ApiClient(
        SessionStore(),
        onUnauthorized: widget.auth.sessionExpired,
      ).dio;

  @override
  void initState() {
    super.initState();
    _listFuture = _loadList();
  }

  Future<List<Map<String, dynamic>>> _loadList() async {
    final response = await _dio.get(
      '/director/centers/${widget.centerId}/incomes',
    );
    final rows = (response.data as Map)['data'];
    if (rows is! List) return const [];
    return rows
        .whereType<Map>()
        .map((e) => Map<String, dynamic>.from(e))
        .toList();
  }

  Future<void> _pickDocuments() async {
    final picked = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: const ['pdf', 'jpg', 'jpeg', 'png'],
    );
    if (picked.isEmpty) return;

    final next = <_PendingIncomeFile>[];
    for (final file in picked) {
      var path = file.path;
      if (path == null) {
        final bytes = await file.readAsBytes();
        final dir = await getTemporaryDirectory();
        final tmp = File('${dir.path}/${file.name}');
        await tmp.writeAsBytes(bytes, flush: true);
        path = tmp.path;
      }
      next.add(_PendingIncomeFile(path: path, name: file.name));
    }

    if (!mounted) return;
    setState(() {
      final remaining = 10 - _attachments.length;
      _attachments.addAll(next.take(remaining < 0 ? 0 : remaining));
    });
  }

  void _removeAttachment(int index) {
    setState(() => _attachments.removeAt(index));
  }

  Future<void> _previewLocal(String path) async {
    await OpenFilex.open(path);
  }

  Future<void> _openSavedDocument(
    int incomeId,
    Map<String, dynamic> document,
  ) async {
    final documentId = '${document['id'] ?? ''}';
    if (documentId.isEmpty) return;
    try {
      final response = await _dio.get<List<int>>(
        '/director/centers/${widget.centerId}/incomes/$incomeId/documents/$documentId',
        queryParameters: const {'download': 1},
        options: Options(responseType: ResponseType.bytes),
      );
      final bytes = response.data ?? const <int>[];
      final dir = await getTemporaryDirectory();
      final rawName = '${document['original_name'] ?? 'document'}';
      final safeName = rawName.replaceAll(RegExp(r'[\\/]'), '-');
      final file = File('${dir.path}/income-$incomeId-$safeName');
      await file.writeAsBytes(Uint8List.fromList(bytes), flush: true);
      await OpenFilex.open(file.path);
    } catch (error) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text('Could not open document: $error')),
      );
    }
  }

  Future<void> _save() async {
    final amount = double.tryParse(_amount.text.trim());
    if (amount == null || amount <= 0) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Enter a valid amount')),
      );
      return;
    }
    if (_category.text.trim().isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Category is required')),
      );
      return;
    }
    setState(() => _saving = true);
    try {
      final form = FormData.fromMap({
        'amount': amount,
        'income_date': DateFormat('yyyy-MM-dd').format(_date),
        'category': _category.text.trim(),
        if (_reference.text.trim().isNotEmpty) 'reference': _reference.text.trim(),
        if (_description.text.trim().isNotEmpty)
          'description': _description.text.trim(),
        'status': 'verified',
      });
      for (final file in _attachments) {
        form.files.add(
          MapEntry(
            'documents[]',
            await MultipartFile.fromFile(file.path, filename: file.name),
          ),
        );
      }
      await _dio.post(
        '/director/centers/${widget.centerId}/incomes',
        data: form,
      );
      _amount.clear();
      _reference.clear();
      _description.clear();
      setState(() {
        _attachments.clear();
        _listFuture = _loadList();
      });
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          const SnackBar(content: Text('Income saved')),
        );
      }
    } catch (error) {
      if (mounted) {
        ScaffoldMessenger.of(context).showSnackBar(
          SnackBar(content: Text('Could not save: $error')),
        );
      }
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  void dispose() {
    _amount.dispose();
    _category.dispose();
    _reference.dispose();
    _description.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: 'Center income',
      showBack: true,
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          TextField(
            controller: _amount,
            keyboardType: const TextInputType.numberWithOptions(decimal: true),
            decoration: const InputDecoration(labelText: 'Amount'),
          ),
          const SizedBox(height: 12),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Income date'),
            subtitle: Text(DateFormat('d MMM yyyy').format(_date)),
            trailing: const Icon(Icons.calendar_month_outlined),
            onTap: () async {
              final picked = await showDatePicker(
                context: context,
                initialDate: _date,
                firstDate: DateTime(2020),
                lastDate: DateTime.now().add(const Duration(days: 365)),
              );
              if (picked != null) setState(() => _date = picked);
            },
          ),
          TextField(
            controller: _category,
            decoration: const InputDecoration(labelText: 'Category'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _reference,
            decoration: const InputDecoration(labelText: 'Reference (optional)'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _description,
            decoration: const InputDecoration(labelText: 'Description'),
            maxLines: 2,
          ),
          const SizedBox(height: 16),
          OutlinedButton.icon(
            onPressed: _saving ? null : _pickDocuments,
            icon: const Icon(Icons.attach_file),
            label: const Text('Add supporting documents'),
          ),
          const SizedBox(height: 8),
          Text(
            'PDF, JPG, JPEG, or PNG. Remove files before saving if needed.',
            style: Theme.of(context).textTheme.bodySmall,
          ),
          for (var index = 0; index < _attachments.length; index++)
            Card(
              margin: const EdgeInsets.only(top: 8),
              child: ListTile(
                leading: _attachments[index].isImage
                    ? ClipRRect(
                        borderRadius: BorderRadius.circular(6),
                        child: Image.file(
                          File(_attachments[index].path),
                          width: 44,
                          height: 44,
                          fit: BoxFit.cover,
                        ),
                      )
                    : const Icon(Icons.picture_as_pdf_outlined),
                title: Text(
                  _attachments[index].name,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                ),
                trailing: Wrap(
                  children: [
                    IconButton(
                      tooltip: 'Preview',
                      onPressed: () => _previewLocal(_attachments[index].path),
                      icon: const Icon(Icons.visibility_outlined),
                    ),
                    IconButton(
                      tooltip: 'Remove',
                      onPressed: _saving ? null : () => _removeAttachment(index),
                      icon: const Icon(Icons.close),
                    ),
                  ],
                ),
              ),
            ),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _saving ? null : _save,
            child: _saving
                ? const SizedBox(
                    width: 22,
                    height: 22,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Text('Save verified income'),
          ),
          const SizedBox(height: 24),
          Text(
            'Recent entries',
            style: Theme.of(context).textTheme.titleMedium,
          ),
          const SizedBox(height: 8),
          FutureBuilder<List<Map<String, dynamic>>>(
            future: _listFuture,
            builder: (context, snapshot) {
              final rows = snapshot.data ?? const [];
              if (rows.isEmpty) {
                return const Text('No income recorded yet.');
              }
              return Column(
                children: [
                  for (final row in rows)
                    Card(
                      margin: const EdgeInsets.only(bottom: 8),
                      child: Padding(
                        padding: const EdgeInsets.fromLTRB(12, 8, 12, 8),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            ListTile(
                              contentPadding: EdgeInsets.zero,
                              title: Text('${row['category']}'),
                              subtitle: Text(
                                '${row['income_date']} · ${row['status']}',
                              ),
                              trailing: Text('₹${row['amount']}'),
                            ),
                            ..._savedDocuments(row),
                          ],
                        ),
                      ),
                    ),
                ],
              );
            },
          ),
        ],
      ),
    );
  }

  List<Widget> _savedDocuments(Map<String, dynamic> row) {
    final documents = row['documents'];
    if (documents is! List || documents.isEmpty) {
      return const [];
    }
    final incomeId = int.tryParse('${row['id']}') ?? 0;
    return [
      for (final item in documents.whereType<Map>())
        ListTile(
          contentPadding: EdgeInsets.zero,
          dense: true,
          leading: const Icon(Icons.attach_file, size: 18),
          title: Text('${item['original_name'] ?? 'Document'}'),
          trailing: TextButton(
            onPressed: incomeId == 0
                ? null
                : () => _openSavedDocument(
                      incomeId,
                      Map<String, dynamic>.from(item),
                    ),
            child: const Text('Open'),
          ),
        ),
    ];
  }
}
