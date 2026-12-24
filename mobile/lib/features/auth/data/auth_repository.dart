import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../../core/network/api_client.dart';
import '../../../core/storage/offline_cache.dart';
import '../../../core/utils/json.dart';
import 'user_profile.dart';

/// Entrar, salir y el perfil. El token se guarda cifrado (Keychain / Keystore).
class AuthRepository {
  AuthRepository(this._api, [FlutterSecureStorage? storage, this._cache]) : _storage = storage ?? const FlutterSecureStorage();

  final Api _api;
  final FlutterSecureStorage _storage;
  final OfflineCache? _cache;

  /// Recupera el token guardado. Devuelve si había uno.
  Future<bool> restoreToken() async {
    _api.token = await _storage.read(key: 'token');
    return _api.token != null;
  }

  Future<void> login(String email, String password) async =>
      _useToken(asString(asMap(await _api.post('/auth/login', {'email': email, 'password': password}))['token']));

  /// Crea la cuenta y entra. [invite] es el código de invitación (el servidor ignora espacios y mayúsculas).
  Future<void> register({required String name, required String email, required String password, String? invite, String? timezone, String? course}) async =>
      _useToken(asString(asMap(await _api.post('/auth/register', {
        'name': name,
        'email': email,
        'password': password,
        'timezone': ?timezone,
        'invite': ?invite,
        'course': ?course, // qué quiere aprender (solo si había más de un curso para elegir)
      }))['token']));

  /// Los cursos abiertos (GET /config → courses), para elegir uno al registrarse: (código, nombre, idioma que se
  /// aprende, idioma del alumno). Vacío si el servidor es viejo o no se puede saber: entonces no se pregunta.
  Future<List<({String code, String name, String learn, String from})>> openCourses() async {
    try {
      final list = asMap(await _api.get('/config'))['courses'];
      return [
        if (list is List)
          for (final c in list)
            if (c is Map && c['code'] is String && c['name'] is String)
              (code: c['code'] as String, name: c['name'] as String, learn: asString(c['learn']), from: asString(c['from'])),
      ];
    } catch (_) {
      return const [];
    }
  }

  /// Si el registro pide código de invitación. Si no se puede saber (sin conexión), se pide por si acaso.
  Future<bool> inviteRequired() async {
    try {
      return asMap(await _api.get('/config'))['invite_required'] != false;
    } catch (_) {
      return true;
    }
  }

  Future<void> demo() async => _useToken(asString(asMap(await _api.post('/auth/demo'))['token']));

  Future<UserProfile> me() async {
    final json = asMap(await _api.get('/me'));
    unawaited(_keep(json));   // writing to disk must not hold the screen
    return UserProfile.fromJson(json);
  }

  /// The last profile seen on this phone, to open the app without internet. Null = none.
  Future<UserProfile?> savedProfile() async {
    try {
      final json = asMap(await _cache?.read('me'));
      return json.isEmpty ? null : UserProfile.fromJson(json);
    } catch (_) {
      return null;
    }
  }

  Future<void> _keep(Object? json) async {
    try {
      await _cache?.write('me', json);
    } catch (_) {}
  }

  Future<void> logout() async {
    try {
      await _api.post('/auth/logout');
    } catch (_) {}
    await clear();
  }

  /// Borra la cuenta y todo lo que tiene (Google Play lo exige). Lanza ApiException si la contraseña no es correcta.
  Future<void> deleteAccount(String password) async {
    await _api.delete('/account', {'password': password});
    await clear();
  }

  Future<void> clear() async {
    _api.token = null;
    await _storage.delete(key: 'token');
    await _keep(null);
  }

  /// Guarda el recordatorio en el servidor y devuelve el perfil actualizado.
  /// [auto] es opcional: si es null no se manda y el servidor deja el que tenía.
  Future<UserProfile> saveReminder({required bool enabled, required String time, required String timezone, bool? auto}) async =>
      UserProfile.fromJson(asMap(await _api.put('/reminders', {'enabled': enabled, 'time': time, 'timezone': timezone, 'auto': ?auto})));

  /// Profesiones y objetivos para elegir.
  Future<(List<ProfileOption>, List<ProfileOption>)> professions() async {
    final j = asMap(await _api.get('/professions'));
    List<ProfileOption> list(String k) => listOf(j[k], (o) => ProfileOption(asString(o['id']), asString(o['label']), asString(o['emoji'])));
    return (list('professions'), list('goals'));
  }

  /// Guarda profesión y objetivo y devuelve el perfil actualizado.
  Future<UserProfile> saveProfile({String? profession, String? goal}) async =>
      UserProfile.fromJson(asMap(await _api.put('/profile', {'profession': profession, 'goal': goal})));

  Future<void> _useToken(String token) async {
    _api.token = token;
    await _storage.write(key: 'token', value: token);
  }

  set onUnauthorized(void Function() f) => _api.onUnauthorized = f;
}

final authRepositoryProvider = Provider<AuthRepository>((ref) => AuthRepository(ref.watch(apiProvider), null, ref.watch(offlineCacheProvider)));
