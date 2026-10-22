import 'package:flutter/foundation.dart';
import 'package:flutter/widgets.dart';

class AppLocalizations {
  const AppLocalizations(this.locale);

  final Locale locale;

  static const supportedLocales = [Locale('en'), Locale('km')];

  static const LocalizationsDelegate<AppLocalizations> delegate =
      _AppLocalizationsDelegate();

  static AppLocalizations of(BuildContext context) =>
      Localizations.of<AppLocalizations>(context, AppLocalizations)!;

  static const _values = <String, Map<String, String>>{
    'en': {
      'app': 'Asset Workspace',
      'home': 'Home',
      'assets': 'Assets',
      'activity': 'Activity',
      'settings': 'Settings',
      'sample': 'Synthetic data — restricted validation only',
      'language': 'ភាសាខ្មែរ',
    },
    'km': {
      'app': 'កន្លែងការងារទ្រព្យសម្បត្តិ',
      'home': 'ទំព័រដើម',
      'assets': 'ទ្រព្យសម្បត្តិ',
      'activity': 'សកម្មភាព',
      'settings': 'ការកំណត់',
      'sample': 'ទិន្នន័យគំរូសិប្បនិម្មិត — សម្រាប់តែការផ្ទៀងផ្ទាត់',
      'language': 'English',
    },
  };

  String text(String key) => _values[locale.languageCode]![key]!;
}

class _AppLocalizationsDelegate
    extends LocalizationsDelegate<AppLocalizations> {
  const _AppLocalizationsDelegate();

  @override
  bool isSupported(Locale locale) => AppLocalizations.supportedLocales.any(
    (supported) => supported.languageCode == locale.languageCode,
  );

  @override
  Future<AppLocalizations> load(Locale locale) =>
      SynchronousFuture(AppLocalizations(locale));

  @override
  bool shouldReload(_AppLocalizationsDelegate old) => false;
}
