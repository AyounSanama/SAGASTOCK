import 'dart:typed_data';

import 'package:dio/dio.dart';

import '../../../core/localization/app_texts.dart';
import '../../../core/localization/material.dart';
import '../../../core/theme/app_theme.dart';
import '../../../core/widgets/app_button.dart';

/// Montre la photo d'une ordonnance. Elle vient du serveur et n'est jamais
/// gardée sur le téléphone.
class PrescriptionPhotoPage extends StatefulWidget {
  const PrescriptionPhotoPage({
    super.key,
    required this.reference,
    required this.info,
    required this.isPdf,
    required this.load,
  });

  final String reference;

  /// Le patient et la date.
  final String info;

  /// Un PDF se lit seulement sur le site.
  final bool isPdf;

  /// Demande la photo au serveur.
  final Future<Uint8List> Function() load;

  @override
  State<PrescriptionPhotoPage> createState() => _PrescriptionPhotoPageState();
}

/// Ce que « PrescriptionPhotoPage » retient pendant qu'on s'en sert.
class _PrescriptionPhotoPageState extends State<PrescriptionPhotoPage> {
  Uint8List? photo;
  String? problem;

  @override
  void initState() {
    super.initState();
    if (!widget.isPdf) _open();
  }

  /// Demande la photo, ou dit pourquoi elle ne vient pas.
  Future<void> _open() async {
    setState(() => problem = null);
    try {
      final bytes = await widget.load();
      if (mounted) setState(() => photo = bytes);
    } on DioException catch (error) {
      _fail(switch (error.response?.statusCode) {
        null =>
          'Pas de réseau. La photo n’est pas gardée sur ce téléphone : réessayez avec Internet.',
        403 => 'Accès non autorisé.',
        404 => 'Cette photo est introuvable.',
        _ => _broken,
      });
    } catch (_) {
      _fail(_broken);
    }
  }

  static const _broken = 'La photo ne peut pas être ouverte. Réessayez.';

  void _fail(String text) {
    if (mounted) setState(() => problem = text);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Ordonnance')),
    body: SafeArea(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  widget.reference,
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
                Text(widget.info, style: TextStyle(color: AppTheme.muted)),
              ],
            ),
          ),
          Expanded(child: _content()),
        ],
      ),
    ),
  );

  /// La photo, un message, ou la roue qui tourne.
  Widget _content() {
    if (widget.isPdf) {
      return _message('Ce document est un PDF. Ouvrez-le sur le site.');
    }
    if (problem case final text?) return _message(text, retry: true);
    final bytes = photo;
    if (bytes == null) return const Center(child: CircularProgressIndicator());
    return Column(
      children: [
        Expanded(
          child: InteractiveViewer(
            maxScale: 5,
            child: Center(
              child: Image.memory(
                bytes,
                fit: BoxFit.contain,
                semanticLabel: tr('Photo de l’ordonnance'),
                errorBuilder: (_, _, _) => _message(_broken),
              ),
            ),
          ),
        ),
        Padding(
          padding: const EdgeInsets.all(12),
          child: Text(
            'Écartez deux doigts pour agrandir.',
            style: TextStyle(color: AppTheme.muted),
          ),
        ),
      ],
    );
  }

  /// Un message au milieu, avec « Réessayer » si cela peut aider.
  Widget _message(String text, {bool retry = false}) => Center(
    child: SingleChildScrollView(
      padding: const EdgeInsets.all(24),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(text, textAlign: TextAlign.center),
          if (retry) ...[
            const SizedBox(height: 16),
            AppButton.secondary(
              label: 'Réessayer',
              icon: Icons.refresh,
              onPressed: _open,
            ),
          ],
        ],
      ),
    ),
  );
}
