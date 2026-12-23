import 'package:flutter/material.dart';

import '../../../core/widgets/design/pg_scaffold.dart';

class InspectionStaticScreen extends StatelessWidget {
  const InspectionStaticScreen({super.key, required this.title, required this.body});

  final String title;
  final String body;

  @override
  Widget build(BuildContext context) {
    return PgPageScaffold(
      title: title,
      showBack: true,
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Text(body, style: const TextStyle(height: 1.5, fontFamily: 'NotoSansDevanagari')),
        ),
      ),
    );
  }
}
