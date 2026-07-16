import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:geolocator/geolocator.dart';

import '../../../core/realtime/realtime_client.dart';
import '../data/driver_repository.dart';

/// Streams device GPS while a trip is in progress: every fix is published
/// as a Reverb client event (low-latency passenger tracking) and pushed to
/// the REST endpoint (authoritative record + ETA computation).
class GpsPublisher {
  GpsPublisher({
    required RealtimeClient realtime,
    required DriverRepository repository,
    Stream<Position>? positionStream,
  })  : _realtime = realtime,
        _repository = repository,
        _positionStream = positionStream;

  final RealtimeClient _realtime;
  final DriverRepository _repository;
  final Stream<Position>? _positionStream;

  StreamSubscription<Position>? _subscription;
  String? _activeTripId;

  bool get isPublishing => _subscription != null;

  Future<bool> start(String tripId) async {
    if (_subscription != null) {
      await stop();
    }

    if (_positionStream == null) {
      final permitted = await _ensurePermission();
      if (!permitted) {
        return false;
      }
    }

    _activeTripId = tripId;
    final stream = _positionStream ??
        Geolocator.getPositionStream(
          locationSettings: const LocationSettings(
            accuracy: LocationAccuracy.high,
            distanceFilter: 50,
          ),
        );

    _subscription = stream.listen((position) => _publish(tripId, position));
    return true;
  }

  Future<void> stop() async {
    await _subscription?.cancel();
    _subscription = null;
    final tripId = _activeTripId;
    _activeTripId = null;
    if (tripId != null) {
      try {
        await _realtime.unsubscribeFromTrip(tripId);
      } catch (e) {
        debugPrint('Realtime unsubscribe failed: $e');
      }
    }
  }

  Future<void> _publish(String tripId, Position position) async {
    final payload = {
      'latitude': position.latitude,
      'longitude': position.longitude,
      'speed_kph': position.speed * 3.6,
      'heading': position.heading,
      'timestamp': position.timestamp.millisecondsSinceEpoch ~/ 1000,
    };

    try {
      await _realtime.publishGps(tripId, payload);
    } catch (e) {
      debugPrint('Realtime GPS publish failed: $e');
    }

    try {
      await _repository.publishGps(
        tripId,
        latitude: position.latitude,
        longitude: position.longitude,
        speedKph: position.speed * 3.6,
        heading: position.heading,
      );
    } catch (e) {
      debugPrint('REST GPS publish failed: $e');
    }
  }

  Future<bool> _ensurePermission() async {
    if (!await Geolocator.isLocationServiceEnabled()) {
      return false;
    }
    var permission = await Geolocator.checkPermission();
    if (permission == LocationPermission.denied) {
      permission = await Geolocator.requestPermission();
    }
    return permission == LocationPermission.always ||
        permission == LocationPermission.whileInUse;
  }
}
