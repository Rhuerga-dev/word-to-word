import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/services/reminder_service.dart';
import '../../../core/network/api_client.dart';
import '../data/auth_repository.dart';
import '../data/user_profile.dart';

/// Quién tiene la sesión: null = nadie (pantalla de entrar). El router escucha este estado.
class AuthController extends AsyncNotifier<UserProfile?> {
  AuthRepository get _repo => ref.read(authRepositoryProvider);

  @override
  Future<UserProfile?> build() async {
    // Si el servidor dice que el token ya no vale, se vuelve a entrar.
    _repo.onUnauthorized = () {
      _repo.clear();
      state = const AsyncData(null);
    };
    if (!await _repo.restoreToken()) return null;
    try {
      return await _repo.me();
    } on ApiException catch (e) {
      if (e.status == 401) {
        await _repo.clear();
        return null;
      }
    } catch (_) {}
    // No internet or a server error is not «session expired»: open with the last profile seen.
    return _repo.savedProfile();
  }

  Future<void> login(String email, String password) async {
    await _repo.login(email, password);
    state = AsyncData(await _repo.me());
  }

  Future<void> register({required String name, required String email, required String password, String? invite, String? course}) async {
    final tz = await ref.read(reminderServiceProvider).timezoneName();
    await _repo.register(name: name, email: email, password: password, invite: invite, timezone: tz, course: course);
    state = AsyncData(await _repo.me());
  }

  Future<void> demo() async {
    await _repo.demo();
    state = AsyncData(await _repo.me());
  }

  /// Borra la cuenta: se cancelan los recordatorios y se vuelve a la pantalla de entrar.
  Future<void> deleteAccount(String password) async {
    await _repo.deleteAccount(password);
    await ref.read(reminderServiceProvider).cancelAll();
    state = const AsyncData(null);
  }

  Future<void> logout() async {
    await ref.read(reminderServiceProvider).cancelAll();
    await _repo.logout();
    state = const AsyncData(null);
  }

  Future<void> saveReminder({required bool enabled, required String time, required String timezone, bool? auto}) async {
    state = AsyncData(await _repo.saveReminder(enabled: enabled, time: time, timezone: timezone, auto: auto));
  }

  Future<void> saveProfile({String? profession, String? goal}) async {
    state = AsyncData(await _repo.saveProfile(profession: profession, goal: goal));
  }

  /// Vuelve a pedir el perfil (por ejemplo, tras cambiar el escalón de español).
  Future<void> refreshProfile() async {
    final p = await _repo.me();
    state = AsyncData(p);
  }

  /// Actualiza solo la escalera de español (contador de usos, escalón).
  void setSpanish(SpanishInfo s) {
    final p = state.value;
    if (p != null) state = AsyncData(p.withSpanish(s));
  }
}

final authControllerProvider = AsyncNotifierProvider<AuthController, UserProfile?>(AuthController.new);

/// La escalera de español del alumno (escalón 1 si aún no hay sesión).
final spanishProvider = Provider<SpanishInfo>((ref) => ref.watch(authControllerProvider).value?.spanish ?? const SpanishInfo());
