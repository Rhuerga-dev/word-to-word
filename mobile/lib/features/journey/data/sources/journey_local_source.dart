import '../../../../core/storage/offline_cache.dart';
import '../../../../core/utils/json.dart';

/// The last answer on the phone, one per account: another account never sees it.
class JourneyLocalSource {
  JourneyLocalSource(this._cache, this.accountId);
  final OfflineCache _cache;
  final int accountId;

  String get _key => 'journey_$accountId';

  /// (day it was saved, the JSON; null = the server said «not for this account»). Null = nothing saved.
  Future<(String, Object?)?> read() async {
    if (accountId <= 0) return null;
    try {
      final j = asMap(await _cache.read(_key));
      return j['day'] is String ? (j['day'] as String, j['journey']) : null;
    } catch (_) {
      return null;
    }
  }

  Future<void> write(String day, Object? journey) async {
    if (accountId <= 0) return;
    try {
      await _cache.write(_key, {'day': day, 'journey': journey});
    } catch (_) {
      // A full disk must not stop the class.
    }
  }
}
