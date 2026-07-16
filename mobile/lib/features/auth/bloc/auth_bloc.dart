import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/auth_repository.dart';
import '../models/auth_user.dart';

// ── Events ─────────────────────────────────────────────────────────

sealed class AuthEvent extends Equatable {
  const AuthEvent();

  @override
  List<Object?> get props => const [];
}

/// App launch: restore any persisted session.
final class AuthStarted extends AuthEvent {
  const AuthStarted();
}

final class AuthLoginRequested extends AuthEvent {
  const AuthLoginRequested({required this.email, required this.password});

  final String email;
  final String password;

  @override
  List<Object?> get props => [email, password];
}

final class AuthRegisterRequested extends AuthEvent {
  const AuthRegisterRequested({
    required this.name,
    required this.email,
    required this.phone,
    required this.password,
  });

  final String name;
  final String email;
  final String phone;
  final String password;

  @override
  List<Object?> get props => [name, email, phone, password];
}

final class AuthLogoutRequested extends AuthEvent {
  const AuthLogoutRequested();
}

// ── States ─────────────────────────────────────────────────────────

enum AuthStatus { unknown, unauthenticated, authenticating, authenticated }

final class AuthState extends Equatable {
  const AuthState._({required this.status, this.user, this.error});

  const AuthState.unknown() : this._(status: AuthStatus.unknown);

  const AuthState.unauthenticated({String? error})
      : this._(status: AuthStatus.unauthenticated, error: error);

  const AuthState.authenticating()
      : this._(status: AuthStatus.authenticating);

  const AuthState.authenticated(AuthUser user)
      : this._(status: AuthStatus.authenticated, user: user);

  final AuthStatus status;
  final AuthUser? user;
  final String? error;

  bool get isAuthenticated => status == AuthStatus.authenticated;

  @override
  List<Object?> get props => [status, user, error];
}

// ── Bloc ───────────────────────────────────────────────────────────

class AuthBloc extends Bloc<AuthEvent, AuthState> {
  AuthBloc({
    required AuthRepository repository,
    Future<void> Function()? onAuthenticated,
    Future<void> Function()? onLoggedOut,
  })  : _repository = repository,
        _onAuthenticated = onAuthenticated,
        _onLoggedOut = onLoggedOut,
        super(const AuthState.unknown()) {
    on<AuthStarted>(_onStarted);
    on<AuthLoginRequested>(_onLogin);
    on<AuthRegisterRequested>(_onRegister);
    on<AuthLogoutRequested>(_onLogout);
  }

  final AuthRepository _repository;

  /// Post-login hook (device-token registration for push).
  final Future<void> Function()? _onAuthenticated;

  /// Pre-logout hook (device-token removal).
  final Future<void> Function()? _onLoggedOut;

  Future<void> _onStarted(AuthStarted event, Emitter<AuthState> emit) async {
    final user = await _repository.restoreSession();
    if (user != null) {
      emit(AuthState.authenticated(user));
      await _onAuthenticated?.call();
    } else {
      emit(const AuthState.unauthenticated());
    }
  }

  Future<void> _onLogin(
    AuthLoginRequested event,
    Emitter<AuthState> emit,
  ) async {
    emit(const AuthState.authenticating());
    try {
      final user = await _repository.login(
        email: event.email,
        password: event.password,
      );
      emit(AuthState.authenticated(user));
      await _onAuthenticated?.call();
    } on ApiException catch (e) {
      emit(AuthState.unauthenticated(error: e.message));
    }
  }

  Future<void> _onRegister(
    AuthRegisterRequested event,
    Emitter<AuthState> emit,
  ) async {
    emit(const AuthState.authenticating());
    try {
      final user = await _repository.register(
        name: event.name,
        email: event.email,
        phone: event.phone,
        password: event.password,
      );
      emit(AuthState.authenticated(user));
      await _onAuthenticated?.call();
    } on ApiException catch (e) {
      emit(AuthState.unauthenticated(error: e.message));
    }
  }

  Future<void> _onLogout(
    AuthLogoutRequested event,
    Emitter<AuthState> emit,
  ) async {
    await _onLoggedOut?.call();
    await _repository.logout();
    emit(const AuthState.unauthenticated());
  }
}
