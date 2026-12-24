import 'dart:async';

import 'package:connectivity_plus/connectivity_plus.dart';

/// Dit si le téléphone a Internet.
class ConnectivityService {
  ConnectivityService({Connectivity? connectivity})
    : _connectivity = connectivity ?? Connectivity();

  final Connectivity _connectivity;

  Future<bool> get hasNetwork async =>
      _hasUsableNetwork(await _connectivity.checkConnectivity());

  /// Prévient quand Internet revient ou s'en va.
  Stream<bool> get networkChanges =>
      _connectivity.onConnectivityChanged.map(_hasUsableNetwork).distinct();

  /// Dit si une vraie connexion est là.
  bool _hasUsableNetwork(List<ConnectivityResult> results) =>
      results.any((result) => result != ConnectivityResult.none);
}
