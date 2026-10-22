import 'package:flutter/material.dart';

import '../l10n/app_localizations.dart';

class AdaptiveDrawerShell extends StatefulWidget {
  const AdaptiveDrawerShell({required this.onLanguageChanged, super.key});

  final ValueChanged<Locale> onLanguageChanged;

  @override
  State<AdaptiveDrawerShell> createState() => _AdaptiveDrawerShellState();
}

class _AdaptiveDrawerShellState extends State<AdaptiveDrawerShell> {
  int _selected = 0;

  static const _icons = [
    Icons.home_outlined,
    Icons.inventory_2_outlined,
    Icons.history_outlined,
    Icons.settings_outlined,
  ];
  static const _keys = ['home', 'assets', 'activity', 'settings'];

  @override
  Widget build(BuildContext context) {
    final strings = AppLocalizations.of(context);
    final wide = MediaQuery.sizeOf(context).width >= 720;
    final content = IndexedStack(
      index: _selected,
      children: List.generate(
        _keys.length,
        (index) => _DrawerDestinationPage(
          key: PageStorageKey(_keys[index]),
          title: strings.text(_keys[index]),
          sampleLabel: strings.text('sample'),
        ),
      ),
    );

    return Scaffold(
      appBar: AppBar(
        title: Text(strings.text('app')),
        actions: [
          TextButton(
            onPressed: () => widget.onLanguageChanged(
              strings.locale.languageCode == 'en'
                  ? const Locale('km')
                  : const Locale('en'),
            ),
            child: Text(strings.text('language')),
          ),
        ],
      ),
      drawer: wide
          ? null
          : NavigationDrawer(
              key: const Key('adaptive-navigation-drawer'),
              selectedIndex: _selected,
              onDestinationSelected: (index) {
                _select(index);
                Navigator.of(context).pop();
              },
              children: [
                const Padding(
                  padding: EdgeInsets.fromLTRB(28, 20, 16, 8),
                  child: Text('Workspace'),
                ),
                ...List.generate(
                  _keys.length,
                  (index) => NavigationDrawerDestination(
                    icon: Icon(_icons[index]),
                    label: Text(strings.text(_keys[index])),
                  ),
                ),
              ],
            ),
      body: wide
          ? Row(
              children: [
                NavigationRail(
                  key: const Key('adaptive-navigation-rail'),
                  selectedIndex: _selected,
                  labelType: NavigationRailLabelType.all,
                  onDestinationSelected: _select,
                  destinations: List.generate(
                    _keys.length,
                    (index) => NavigationRailDestination(
                      icon: Icon(_icons[index]),
                      label: Text(strings.text(_keys[index])),
                    ),
                  ),
                ),
                const VerticalDivider(width: 1),
                Expanded(child: content),
              ],
            )
          : content,
    );
  }

  void _select(int index) => setState(() => _selected = index);
}

class _DrawerDestinationPage extends StatefulWidget {
  const _DrawerDestinationPage({
    required this.title,
    required this.sampleLabel,
    super.key,
  });

  final String title;
  final String sampleLabel;

  @override
  State<_DrawerDestinationPage> createState() => _DrawerDestinationPageState();
}

class _DrawerDestinationPageState extends State<_DrawerDestinationPage> {
  int _visits = 0;

  @override
  Widget build(BuildContext context) => ListView(
    padding: const EdgeInsets.all(24),
    children: [
      Text(widget.title, style: Theme.of(context).textTheme.headlineMedium),
      const SizedBox(height: 8),
      Text(widget.sampleLabel),
      const SizedBox(height: 24),
      FilledButton(
        onPressed: () => setState(() => _visits++),
        child: Text('State $_visits', key: const Key('state-counter')),
      ),
    ],
  );
}
