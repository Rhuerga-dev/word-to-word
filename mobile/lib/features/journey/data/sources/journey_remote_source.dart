import '../../../../core/network/api_client.dart';

class JourneyRemoteSource {
  JourneyRemoteSource(this._api);
  final Api _api;

  Future<Object?> journey() async => _api.get('/journey');
  Future<Object?> suggestion(String id, bool accept) async => _api.post('/journey/suggestion', {'id': id, 'accept': accept});
  Future<Object?> startTest() async => _api.post('/journey/test');
  Future<Object?> finishTest(String id) async => _api.post('/journey/test/$id/finish');
}
