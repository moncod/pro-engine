import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:tor2build_mobile/src/app.dart';

void main() {
  testWidgets('uses a drawer on a phone and preserves destination state', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(390, 844);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(const Tor2BuildMobileApp());
    expect(find.byKey(const Key('adaptive-navigation-rail')), findsNothing);
    tester.state<ScaffoldState>(find.byType(Scaffold)).openDrawer();
    await tester.pumpAndSettle();
    expect(find.byKey(const Key('adaptive-navigation-drawer')), findsOneWidget);
    await tester.tap(find.text('Assets'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('State 0'));
    await tester.tap(find.byIcon(Icons.menu));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Home'));
    await tester.pumpAndSettle();
    await tester.tap(find.byIcon(Icons.menu));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Assets'));
    await tester.pumpAndSettle();
    expect(find.text('State 1'), findsOneWidget);
  });

  testWidgets('uses a navigation rail on a large window', (tester) async {
    tester.view.physicalSize = const Size(1024, 768);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);

    await tester.pumpWidget(const Tor2BuildMobileApp());
    expect(find.byKey(const Key('adaptive-navigation-rail')), findsOneWidget);
    expect(find.byIcon(Icons.menu), findsNothing);
  });

  testWidgets('switches drawer destinations to Khmer', (tester) async {
    await tester.pumpWidget(const Tor2BuildMobileApp());
    await tester.tap(find.text('ភាសាខ្មែរ'));
    await tester.pumpAndSettle();
    tester.state<ScaffoldState>(find.byType(Scaffold)).openDrawer();
    await tester.pumpAndSettle();
    expect(find.text('ទំព័រដើម'), findsWidgets);
    expect(find.textContaining('ទិន្នន័យគំរូសិប្បនិម្មិត'), findsOneWidget);
  });
}
