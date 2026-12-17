import 'package:fieldtrack/core/updates/distribution.dart';
import 'package:fieldtrack/modules/attendance/route_tracking/location_disclosure.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('Play distribution does not install an APK', () {
    expect(DistributionChannel.installsApk(playStore: true), isFalse);
    expect(DistributionChannel.installsApk(playStore: false), isTrue);
    expect(
      DistributionChannel.playStoreListing,
      'https://play.google.com/store/apps/details?id=com.codevizor.skillnexus',
    );
  });

  testWidgets('location disclosure shows English and Marathi and decline is explicit', (
    tester,
  ) async {
    LocationDisclosureChoice? choice;
    await tester.pumpWidget(
      MaterialApp(
        home: Builder(
          builder: (context) => TextButton(
            onPressed: () async {
              choice = await LocationDisclosurePage.open(context);
            },
            child: const Text('Open'),
          ),
        ),
      ),
    );

    await tester.tap(find.text('Open'));
    await tester.pumpAndSettle();

    expect(find.textContaining('even when the app is closed or not in use'), findsOneWidget);
    final marathi = tester.widget<Text>(
      find.byKey(const Key('location-disclosure-marathi')),
    );
    expect(marathi.data, LocationDisclosureCopy.marathiTitle);
    expect(marathi.data, contains('स्थान'));
    expect(find.text('Allow route tracking'), findsOneWidget);

    await tester.tap(find.byKey(const Key('location-disclosure-decline')));
    await tester.pumpAndSettle();

    expect(choice, LocationDisclosureChoice.continueWithoutTracking);
  });
}
