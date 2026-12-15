import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:permission_handler/permission_handler.dart';

import '../core/airmius_api_client.dart';
import '../core/airmius_l10n.dart';
import '../core/airmius_services_scope.dart';

bool isAirmiusInventoryQrPayload(String value) {
  final normalized = value.trim();
  return normalized.length <= 2048 &&
      RegExp(r'^airmius-inventory:[A-Za-z0-9_-]{16,}$').hasMatch(normalized);
}

enum _InventoryScanStatus { searching, wrongCode, checking, valid, error }

class ClubInventoryQrScannerScreen extends StatefulWidget {
  const ClubInventoryQrScannerScreen({required this.clubId, super.key});

  final int clubId;

  @override
  State<ClubInventoryQrScannerScreen> createState() =>
      _ClubInventoryQrScannerScreenState();
}

class _ClubInventoryQrScannerScreenState
    extends State<ClubInventoryQrScannerScreen>
    with WidgetsBindingObserver {
  final MobileScannerController _controller = MobileScannerController(
    detectionSpeed: DetectionSpeed.noDuplicates,
  );
  _InventoryScanStatus _status = _InventoryScanStatus.searching;
  String? _detail;
  bool _processing = false;
  int _statusGeneration = 0;

  String t(String key) => AirmiusScope.of(context).t(key);

  AirmiusApiClient get _client {
    final services = AirmiusServicesScope.of(context);
    return services.clientForSession(services.authState.session);
  }

  @override
  void initState() {
    super.initState();
    // With an external controller mobile_scanner leaves lifecycle handling to us.
    WidgetsBinding.instance.addObserver(this);
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (_controller.value.isStarting || _processing) return;
    if (state == AppLifecycleState.inactive && _controller.value.isRunning) {
      unawaited(_controller.stop());
    } else if (state == AppLifecycleState.resumed) {
      unawaited(_resumeCamera());
    }
  }

  Future<void> _resumeCamera() async {
    // Returning without granting access must not prompt the user again.
    if (_controller.value.error?.errorCode ==
            MobileScannerErrorCode.permissionDenied &&
        !await Permission.camera.isGranted) {
      return;
    }
    if (!mounted ||
        _processing ||
        _controller.value.isRunning ||
        _controller.value.isStarting ||
        WidgetsBinding.instance.lifecycleState != AppLifecycleState.resumed) {
      return;
    }
    await _controller.start();
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _statusGeneration++;
    _controller.dispose();
    super.dispose();
  }

  Future<void> _onDetect(BarcodeCapture capture) async {
    if (_processing) return;

    final values = capture.barcodes
        .map((barcode) => barcode.rawValue?.trim())
        .whereType<String>()
        .where((value) => value.isNotEmpty)
        .toList();
    if (values.isEmpty) return;

    String? payload;
    for (final value in values) {
      if (isAirmiusInventoryQrPayload(value)) {
        payload = value;
        break;
      }
    }
    if (payload == null) {
      if (_status != _InventoryScanStatus.wrongCode) {
        HapticFeedback.selectionClick();
        _showTemporaryStatus(_InventoryScanStatus.wrongCode);
      }
      return;
    }

    _processing = true;
    final generation = ++_statusGeneration;
    HapticFeedback.mediumImpact();
    setState(() {
      _status = _InventoryScanStatus.checking;
      _detail = null;
    });
    try {
      await _controller.stop();
      if (!mounted || generation != _statusGeneration) return;
      final response = await _client.scanClubInventoryItem(
        widget.clubId,
        payload,
      );
      final data = response['data'];
      if (!mounted || generation != _statusGeneration) return;
      if (data is! Map) {
        throw const FormatException('Missing inventory item');
      }
      final item = Map<String, dynamic>.from(data);
      HapticFeedback.heavyImpact();
      setState(() => _status = _InventoryScanStatus.valid);
      await Future<void>.delayed(const Duration(milliseconds: 550));
      if (mounted && generation == _statusGeneration) {
        Navigator.pop(context, item);
      }
    } on AirmiusApiException catch (error) {
      if (!mounted || generation != _statusGeneration) return;
      setState(() {
        _status = _InventoryScanStatus.error;
        _detail = switch (error.statusCode) {
          403 => t('inventory.scannerNoAccess'),
          404 => t('inventory.scannerWrongClubOrInvalid'),
          410 => t('inventory.scannerRevoked'),
          _ => error.userMessage,
        };
      });
    } catch (_) {
      if (!mounted || generation != _statusGeneration) return;
      setState(() {
        _status = _InventoryScanStatus.error;
        _detail = t('inventory.scannerCheckFailed');
      });
    }
  }

  void _showTemporaryStatus(_InventoryScanStatus status) {
    final generation = ++_statusGeneration;
    setState(() {
      _status = status;
      _detail = null;
    });
    Future<void>.delayed(const Duration(milliseconds: 2400), () {
      if (!mounted || _processing || generation != _statusGeneration) return;
      setState(() => _status = _InventoryScanStatus.searching);
    });
  }

  void _continueScanning() {
    _statusGeneration++;
    setState(() {
      _status = _InventoryScanStatus.searching;
      _detail = null;
      _processing = false;
    });
    unawaited(_resumeCamera());
  }

  String get _statusText => switch (_status) {
    _InventoryScanStatus.searching => t('inventory.scannerSearching'),
    _InventoryScanStatus.wrongCode => t('inventory.scannerWrongCode'),
    _InventoryScanStatus.checking => t('inventory.scannerChecking'),
    _InventoryScanStatus.valid => t('inventory.scannerValid'),
    _InventoryScanStatus.error => _detail ?? t('inventory.scannerCheckFailed'),
  };

  IconData get _statusIcon => switch (_status) {
    _InventoryScanStatus.searching => Icons.qr_code_scanner,
    _InventoryScanStatus.wrongCode => Icons.qr_code_2_outlined,
    _InventoryScanStatus.checking => Icons.manage_search,
    _InventoryScanStatus.valid => Icons.check_circle,
    _InventoryScanStatus.error => Icons.error_outline,
  };

  Color _statusColor(BuildContext context) => switch (_status) {
    _InventoryScanStatus.searching => Theme.of(context).colorScheme.primary,
    _InventoryScanStatus.wrongCode => Colors.orange,
    _InventoryScanStatus.checking => Colors.lightBlue,
    _InventoryScanStatus.valid => Colors.green,
    _InventoryScanStatus.error => Theme.of(context).colorScheme.error,
  };

  @override
  Widget build(BuildContext context) {
    final statusColor = _statusColor(context);
    return Scaffold(
      backgroundColor: Colors.black,
      appBar: AppBar(
        title: Text(t('inventory.scannerTitle')),
        backgroundColor: Colors.black,
        foregroundColor: Colors.white,
      ),
      body: MobileScanner(
        controller: _controller,
        onDetect: _onDetect,
        errorBuilder: (_, error) => InventoryCameraError(
          denied: error.errorCode == MobileScannerErrorCode.permissionDenied,
          retry: _controller.start,
        ),
        overlayBuilder: (_, _) => Stack(
          fit: StackFit.expand,
          children: [
            IgnorePointer(
              child: Center(
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 180),
                  width: 250,
                  height: 250,
                  decoration: BoxDecoration(
                    border: Border.all(color: statusColor, width: 4),
                    borderRadius: BorderRadius.circular(24),
                  ),
                ),
              ),
            ),
            Positioned(
              left: 16,
              right: 16,
              bottom: 24,
              child: SafeArea(
                top: false,
                child: AnimatedContainer(
                  duration: const Duration(milliseconds: 180),
                  padding: const EdgeInsets.all(16),
                  decoration: BoxDecoration(
                    color: Colors.black.withValues(alpha: 0.82),
                    border: Border.all(color: statusColor, width: 1.5),
                    borderRadius: BorderRadius.circular(18),
                  ),
                  child: Row(
                    children: [
                      if (_status == _InventoryScanStatus.checking)
                        SizedBox(
                          width: 24,
                          height: 24,
                          child: CircularProgressIndicator(
                            strokeWidth: 2.5,
                            color: statusColor,
                          ),
                        )
                      else
                        Icon(_statusIcon, color: statusColor, size: 28),
                      const SizedBox(width: 12),
                      Expanded(
                        child: Column(
                          mainAxisSize: MainAxisSize.min,
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              _statusText,
                              style: const TextStyle(
                                color: Colors.white,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                            if (_status == _InventoryScanStatus.searching) ...[
                              const SizedBox(height: 4),
                              Text(
                                t('inventory.scannerHint'),
                                style: const TextStyle(color: Colors.white70),
                              ),
                            ],
                          ],
                        ),
                      ),
                      if (_status == _InventoryScanStatus.wrongCode ||
                          _status == _InventoryScanStatus.error)
                        TextButton(
                          onPressed: _continueScanning,
                          child: Text(t('inventory.scannerContinue')),
                        ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}

class InventoryCameraError extends StatelessWidget {
  const InventoryCameraError({
    required this.denied,
    required this.retry,
    super.key,
  });

  final bool denied;
  final VoidCallback retry;

  @override
  Widget build(BuildContext context) {
    final t = AirmiusScope.of(context).t;
    return Center(
      child: SingleChildScrollView(
        padding: const EdgeInsets.all(24),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            const Icon(
              Icons.no_photography_outlined,
              color: Colors.white,
              size: 40,
            ),
            const SizedBox(height: 16),
            Semantics(
              liveRegion: true,
              child: Text(
                t(
                  denied
                      ? 'inventory.scannerPermissionDenied'
                      : 'inventory.scannerCameraFailed',
                ),
                textAlign: TextAlign.center,
                style: const TextStyle(color: Colors.white),
              ),
            ),
            const SizedBox(height: 16),
            if (denied)
              FilledButton.icon(
                onPressed: openAppSettings,
                icon: const Icon(Icons.settings_outlined),
                label: Text(t('permissions.settings')),
              ),
            TextButton(
              onPressed: retry,
              style: TextButton.styleFrom(foregroundColor: Colors.white),
              child: Text(t('common.retry')),
            ),
          ],
        ),
      ),
    );
  }
}
