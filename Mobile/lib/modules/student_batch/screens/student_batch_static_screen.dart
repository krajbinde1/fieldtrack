import 'package:flutter/material.dart';

import '../../../core/widgets/design/pg_scaffold.dart';
import '../../inspection/inspection_theme.dart';

class StudentBatchStaticScreen extends StatelessWidget {
  const StudentBatchStaticScreen({super.key, required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: title,
      showBack: true,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 24),
          child: Text(body, style: const TextStyle(color: InspectionTheme.navy, height: 1.45)),
        ),
      ),
    );
  }
}
