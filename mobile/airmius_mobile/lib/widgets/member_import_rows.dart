import 'package:flutter/material.dart';

/// The confirmation dialog must expose every server row, even on a phone.
class MemberImportRows extends StatefulWidget {
  const MemberImportRows({
    required this.items,
    required this.itemBuilder,
    required this.pageSize,
    super.key,
  }) : assert(pageSize > 0);

  final List<Map> items;
  final Widget Function(Map) itemBuilder;
  final int pageSize;

  @override
  State<MemberImportRows> createState() => _MemberImportRowsState();
}

class _MemberImportRowsState extends State<MemberImportRows> {
  int _start = 0;

  @override
  void didUpdateWidget(MemberImportRows oldWidget) {
    super.didUpdateWidget(oldWidget);
    if (widget.items != oldWidget.items ||
        widget.pageSize != oldWidget.pageSize) {
      _start = 0;
    }
  }

  @override
  Widget build(BuildContext context) {
    final total = widget.items.length;
    final page = widget.items.skip(_start).take(widget.pageSize);
    final end = _start + page.length;
    final labels = MaterialLocalizations.of(context);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        if (total > widget.pageSize)
          Wrap(
            alignment: WrapAlignment.spaceBetween,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: [
              IconButton(
                tooltip: labels.previousPageTooltip,
                icon: const Icon(Icons.chevron_left),
                onPressed: _start == 0
                    ? null
                    : () => setState(() => _start -= widget.pageSize),
              ),
              Semantics(
                liveRegion: true,
                child: Text(
                  labels.pageRowsInfoTitle(_start + 1, end, total, false),
                ),
              ),
              IconButton(
                tooltip: labels.nextPageTooltip,
                icon: const Icon(Icons.chevron_right),
                onPressed: end == total
                    ? null
                    : () => setState(() => _start += widget.pageSize),
              ),
            ],
          ),
        for (final item in page) widget.itemBuilder(item),
      ],
    );
  }
}
