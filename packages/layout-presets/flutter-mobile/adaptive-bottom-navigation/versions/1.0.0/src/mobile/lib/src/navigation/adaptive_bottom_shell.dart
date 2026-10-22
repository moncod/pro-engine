import 'package:flutter/material.dart';

import '../l10n/app_localizations.dart';

class AdaptiveBottomShell extends StatefulWidget {
  const AdaptiveBottomShell({required this.onLanguageChanged, super.key});

  final ValueChanged<Locale> onLanguageChanged;

  @override
  State<AdaptiveBottomShell> createState() => _AdaptiveBottomShellState();
}

class _AdaptiveBottomShellState extends State<AdaptiveBottomShell> {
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
    final destinations = List.generate(
      _keys.length,
      (index) => NavigationDestination(
        icon: Icon(_icons[index]),
        label: strings.text(_keys[index]),
      ),
    );
    final wide = MediaQuery.sizeOf(context).width >= 720;
    final content = IndexedStack(
      index: _selected,
      children: List.generate(
        _keys.length,
        (index) => _DestinationPage(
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
      body: wide
          ? Row(
              children: [
                NavigationRail(
                  key: const Key('adaptive-navigation-rail'),
                  selectedIndex: _selected,
                  labelType: NavigationRailLabelType.all,
                  onDestinationSelected: _select,
                  destinations: destinations
                      .map(
                        (destination) => NavigationRailDestination(
                          icon: destination.icon,
                          label: Text(destination.label),
                        ),
                      )
                      .toList(),
                ),
                const VerticalDivider(width: 1),
                Expanded(child: content),
              ],
            )
          : content,
      bottomNavigationBar: wide
          ? null
          : NavigationBar(
              key: const Key('adaptive-bottom-navigation'),
              selectedIndex: _selected,
              onDestinationSelected: _select,
              destinations: destinations,
            ),
    );
  }

  void _select(int index) => setState(() => _selected = index);
}

class _DestinationPage extends StatefulWidget {
  const _DestinationPage({
    required this.title,
    required this.sampleLabel,
    super.key,
  });

  final String title;
  final String sampleLabel;

  @override
  State<_DestinationPage> createState() => _DestinationPageState();
}

class _DestinationPageState extends State<_DestinationPage> {
  int _visits = 0;

  @override
  Widget build(BuildContext context) {
    return ListView(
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
}
