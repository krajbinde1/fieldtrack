import 'dart:io';
import 'dart:ui' as ui;

import 'package:flutter/material.dart';
import 'package:geolocator/geolocator.dart';
import 'package:image_picker/image_picker.dart';
import 'package:path_provider/path_provider.dart';

class InspectionCaptureResult {
  const InspectionCaptureResult({
    required this.file,
    required this.latitude,
    required this.longitude,
    required this.accuracy,
    required this.capturedAt,
  });

  final File file;
  final double latitude;
  final double longitude;
  final double accuracy;
  final DateTime capturedAt;
}

class InspectionEvidenceCapture {
  static Future<InspectionCaptureResult> capture() async {
    final serviceEnabled = await Geolocator.isLocationServiceEnabled();
    if (!serviceEnabled) {
      throw Exception('Location is turned off. Enable GPS and retry.');
    }
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    if (permission == LocationPermission.denied || permission == LocationPermission.deniedForever) {
      throw Exception('Location permission is required to capture inspection evidence.');
    }

    final picked = await ImagePicker().pickImage(source: ImageSource.camera, imageQuality: 85);
    if (picked == null) {
      throw Exception('Camera capture was cancelled.');
    }

    final position = await Geolocator.getCurrentPosition(
      locationSettings: const LocationSettings(accuracy: LocationAccuracy.high),
    );
    if (position.latitude == 0 && position.longitude == 0) {
      throw Exception('A valid GPS location could not be obtained. Retry capture.');
    }

    final capturedAt = DateTime.now();
    final stamped = await _watermark(
      File(picked.path),
      'GPS ${position.latitude.toStringAsFixed(6)}, ${position.longitude.toStringAsFixed(6)}\n'
      '${capturedAt.toIso8601String().substring(0, 19).replaceFirst('T', ' ')}',
    );
    if (await stamped.length() > 8 * 1024 * 1024) {
      throw Exception('The captured photo is too large. Retake the photo.');
    }

    return InspectionCaptureResult(
      file: stamped,
      latitude: position.latitude,
      longitude: position.longitude,
      accuracy: position.accuracy,
      capturedAt: capturedAt,
    );
  }

  static Future<File> _watermark(File source, String text) async {
    final bytes = await source.readAsBytes();
    final codec = await ui.instantiateImageCodec(bytes);
    final frame = await codec.getNextFrame();
    final image = frame.image;
    const maxSide = 1600.0;
    final longest = image.width > image.height ? image.width.toDouble() : image.height.toDouble();
    final scale = longest > maxSide ? maxSide / longest : 1.0;
    final width = (image.width * scale).round();
    final height = (image.height * scale).round();
    final recorder = ui.PictureRecorder();
    final canvas = Canvas(recorder);
    canvas.scale(scale);
    canvas.drawImage(image, Offset.zero, Paint());
    canvas.scale(1 / scale);
    final builder = ui.ParagraphBuilder(ui.ParagraphStyle(fontSize: 22, fontWeight: FontWeight.w700))
      ..pushStyle(ui.TextStyle(color: const Color(0xFFFFFFFF)))
      ..addText(text);
    final paragraph = builder.build()..layout(ui.ParagraphConstraints(width: width.toDouble() - 32));
    final top = height - paragraph.height - 24;
    canvas.drawRect(
      Rect.fromLTWH(0, top - 12, width.toDouble(), paragraph.height + 36),
      Paint()..color = const Color(0x99000000),
    );
    canvas.drawParagraph(paragraph, Offset(16, top));
    final picture = recorder.endRecording();
    final stamped = await picture.toImage(width, height);
    final png = await stamped.toByteData(format: ui.ImageByteFormat.png);
    final dir = await getTemporaryDirectory();
    final out = File('${dir.path}/inspection-evidence-${DateTime.now().millisecondsSinceEpoch}.png');
    await out.writeAsBytes(png!.buffer.asUint8List(), flush: true);
    return out;
  }
}
