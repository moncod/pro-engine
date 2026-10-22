import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tor2build_mobile/src/app.dart';

void main() {
  testWidgets(
    'uses bottom navigation on a phone and preserves destination state',
    (tester) async {
      tester.view.physicalSize = const Size(390, 844);
      tester.view.devicePixelRatio = 1;
      addTearDown(tester.view.resetPhysicalSize);
      addTearDown(tester.view.resetDevicePixelRatio);

      await tester.pumpWidget(const Tor2BuildMobileApp());
      expect(
        find.byKey(const Key('adaptive-bottom-navigation')),
        findsOneWidget,
      );
      expect(find.byKey(const Key('adaptive-navigation-rail')), findsNothing);

      final navigation = find.byKey(const Key('adaptive-bottom-navigation'));
      await tester.tap(
        find.descendant(of: navigation, matching: find.text('Assets')),
      );
      await tester.pumpAndSettle();
      await tester.tap(find.text('State 0'));
      await tester.tap(
        find.descendant(of: navigation, matching: find.text('Home')),
      );
      await tester.tap(
        find.descendant(of: navigation, matching: find.text('Assets')),
      );
      await tester.pumpAndSettle();
      expect(find.text('State 1'), findsOneWidget);
    },
  );

  testWidgets('uses a navigation rail on a large window', (tester) async {
    tester.view.physicalSize = const Size(1024, 768);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(const Tor2BuildMobileApp());
    expect(find.byKey(const Key('adaptive-navigation-rail')), findsOneWidget);
    expect(find.byKey(const Key('adaptive-bottom-navigation')), findsNothing);
  });

  testWidgets('switches between English and Khmer labels', (tester) async {
    await tester.pumpWidget(const Tor2BuildMobileApp());
    await tester.tap(find.text('ភាសាខ្មែរ'));
    await tester.pumpAndSettle();
    expect(find.text('ទំព័រដើម'), findsWidgets);
    expect(find.textContaining('ទិន្នន័យគំរូសិប្បនិម្មិត'), findsOneWidget);
  });
}
