import 'dart:async';

import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart';

import '../config/app_config.dart';
import 'connectivity_service.dart';
import 'local_server_finder.dart';

/// Où en est le téléphone avec le serveur PharmaCare.
enum ServerState {
  /// Le serveur répond : le travail part tout de suite.
  online('En ligne'),

  /// Internet est là, mais le serveur ne répond pas.
  unreachable('Serveur injoignable'),

  /// Le téléphone n'a pas Internet.
  offline('Hors connexion');

  const ServerState(this.label);

  /// Le mot montré à la personne.
  final String label;

  /// Le même mot, au début d'une phrase des tableaux de bord.
  String get opening => this == offline ? 'Hors ligne' : label;
}

/// Surveille le serveur et prévient les écrans quand il part ou revient.
class ServerStatus with WidgetsBindingObserver {
  ServerStatus({
    ConnectivityService? connectivity,
    Future<bool> Function(String address)? ping,
    Future<String?> Function()? find,
  }) : _connectivity = connectivity ?? ConnectivityService(),
       _ping = ping ?? _askServer,
       _find = find ?? LocalServerFinder().find;

  /// Le même gardien pour toute l'application.
  static ServerStatus shared = ServerStatus();

  /// Sans réponse, on redemande toutes les 15 secondes.
  static const retryDelay = Duration(seconds: 15);

  /// Quand tout va bien, une vérification sur quatre suffit (une par minute).
  static const _calmTurns = 4;

  final ConnectivityService _connectivity;
  final Future<bool> Function(String address) _ping;
  final Future<String?> Function() _find;

  /// L'état connu. Vide tant qu'aucune vérification n'est finie.
  final ValueNotifier<ServerState?> state = ValueNotifier(null);

  /// L'adresse qui marche en ce moment.
  String address = AppConfig.apiBaseUrl;

  Timer? _timer;
  StreamSubscription<bool>? _network;
  Future<void>? _checking;
  int _turn = 0;

  /// Vrai ou faux si on le sait, vide sinon.
  bool? get isOnline =>
      state.value == null ? null : state.value == ServerState.online;

  /// Commence à surveiller. À appeler une fois, au démarrage.
  void start() {
    if (_timer != null) return;
    WidgetsBinding.instance.addObserver(this);
    _network = _connectivity.networkChanges.listen(
      (_) => check(),
      onError: (Object _) {},
    );
    _wake();
  }

  /// Arrête de surveiller.
  void stop() {
    WidgetsBinding.instance.removeObserver(this);
    _timer?.cancel();
    _timer = null;
    _network?.cancel();
    _network = null;
  }

  /// Vérifie maintenant, puis à intervalles réguliers.
  void _wake() {
    _timer?.cancel();
    _timer = Timer.periodic(retryDelay, (_) {
      _turn++;
      if (isOnline != true || _turn % _calmTurns == 0) check();
    });
    check();
  }

  /// Application rouverte : on vérifie. Application cachée : on se repose,
  /// pour ne pas user la batterie.
  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _wake();
    } else if (state == AppLifecycleState.paused) {
      _timer?.cancel();
    }
  }

  /// Le serveur vient de répondre à une demande.
  void reached() {
    if (_timer != null) state.value = ServerState.online;
  }

  /// Une demande est restée sans réponse : on vérifie pour de bon.
  void doubt() {
    if (_timer != null) unawaited(check());
  }

  /// Demande au serveur s'il est là. Une seule vérification à la fois.
  Future<void> check() =>
      _checking ??= _check().whenComplete(() => _checking = null);

  /// Essaie de joindre le serveur, et note s’il répond.
  Future<void> _check() async {
    // L'adresse qui marchait, puis l'adresse de départ.
    for (final known in {address, AppConfig.apiBaseUrl}) {
      if (await _ping(known)) return _found(known);
    }
    // Version d'essai seulement : l'ordinateur est peut-être sur le Wi-Fi.
    final near = await _find();
    if (near != null) return _found(near);
    bool network;
    try {
      network = await _connectivity.hasNetwork;
    } catch (_) {
      network = false;
    }
    state.value = network ? ServerState.unreachable : ServerState.offline;
  }

  /// Le serveur a répondu : on garde son adresse, on est en ligne.
  void _found(String where) {
    address = where;
    state.value = ServerState.online;
  }

  /// Une toute petite question au serveur. Vrai s'il répond bien.
  static Future<bool> _askServer(String address) async {
    final dio = Dio(
      BaseOptions(
        connectTimeout: const Duration(seconds: 4),
        receiveTimeout: const Duration(seconds: 8),
      ),
    );
    try {
      final answer = await dio.get<dynamic>('$address/health');
      final data = answer.data;
      return data is Map && data['service'] == 'sagastock-api';
    } catch (_) {
      return false;
    } finally {
      dio.close(force: true);
    }
  }
}
