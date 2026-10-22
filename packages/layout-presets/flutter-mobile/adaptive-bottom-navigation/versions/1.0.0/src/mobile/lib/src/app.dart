import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'l10n/app_localizations.dart';
import 'navigation/adaptive_bottom_shell.dart';
import 'theme/app_theme.dart';

class Tor2BuildMobileApp extends StatefulWidget {
  const Tor2BuildMobileApp({super.key});

  @override
  State<Tor2BuildMobileApp> createState() => _Tor2BuildMobileAppState();
}

class _Tor2BuildMobileAppState extends State<Tor2BuildMobileApp> {
  Locale _locale = const Locale('en');

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      debugShowCheckedModeBanner: false,
      locale: _locale,
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: const [
        AppLocalizations.delegate,
        GlobalMaterialLocalizations.delegate,
        GlobalWidgetsLocalizations.delegate,
        GlobalCupertinoLocalizations.delegate,
      ],
      theme: buildAppTheme(),
      home: AdaptiveBottomShell(
        onLanguageChanged: (locale) => setState(() => _locale = locale),
      ),
    );
  }
}
