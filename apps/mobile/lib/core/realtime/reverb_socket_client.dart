import 'dart:async';
import 'dart:convert';
import 'package:web_socket_channel/web_socket_channel.dart';

/// Parsed realtime event received from Laravel Reverb (Pusher wire protocol).
class ReverbEvent {
  const ReverbEvent({
    required this.eventName,
    required this.channel,
    required this.data,
  });

  final String eventName;
  final String? channel;
  final Map<String, dynamic> data;
}

typedef WebSocketFactory = WebSocketChannel Function(Uri uri);
typedef PrivateChannelAuthorizer = Future<String?> Function(
  String socketId,
  String channelName,
);

/// PRD Section 16 & 17: Lightweight Laravel Reverb WebSocket client supporting
/// Pusher wire protocol, private-channel Sanctum auth, and exponential backoff reconnect.
class ReverbSocketClient {
  ReverbSocketClient({
    required this.wsUri,
    required this.channels,
    this.authorizer,
    WebSocketFactory? channelFactory,
  }) : _channelFactory = channelFactory ?? WebSocketChannel.connect;

  final Uri wsUri;
  final List<String> channels;
  final PrivateChannelAuthorizer? authorizer;
  final WebSocketFactory _channelFactory;

  final _controller = StreamController<ReverbEvent>.broadcast();
  WebSocketChannel? _socket;
  StreamSubscription<dynamic>? _sub;
  Timer? _reconnectTimer;
  int _reconnectAttempt = 0;
  bool _disposed = false;

  Stream<ReverbEvent> get events => _controller.stream;

  void connect() {
    if (_disposed) return;
    _sub?.cancel();
    _socket?.sink.close();

    try {
      _socket = _channelFactory(wsUri);
      _sub = _socket!.stream.listen(
        _handleRawFrame,
        onError: (_) => _scheduleReconnect(),
        onDone: _scheduleReconnect,
      );
    } catch (_) {
      _scheduleReconnect();
    }
  }

  Future<void> _handleRawFrame(dynamic raw) async {
    if (raw is! String) return;
    Map<String, dynamic> frame;
    try {
      frame = jsonDecode(raw) as Map<String, dynamic>;
    } catch (_) {
      return;
    }

    final eventName = frame['event']?.toString() ?? '';
    final channel = frame['channel']?.toString();
    final rawData = frame['data'];
    Map<String, dynamic> parsedData = const {};
    if (rawData is String && rawData.isNotEmpty) {
      try {
        final decoded = jsonDecode(rawData);
        if (decoded is Map<String, dynamic>) parsedData = decoded;
      } catch (_) {}
    } else if (rawData is Map<String, dynamic>) {
      parsedData = rawData;
    }

    if (eventName == 'pusher:connection_established') {
      _reconnectAttempt = 0;
      final socketId = parsedData['socket_id']?.toString() ?? '';
      await _subscribeChannels(socketId);
      return;
    }

    if (eventName == 'pusher:ping') {
      _socket?.sink.add(jsonEncode({'event': 'pusher:pong', 'data': const {}}));
      return;
    }

    if (!eventName.startsWith('pusher:') && !eventName.startsWith('pusher_internal:')) {
      _controller.add(ReverbEvent(
        eventName: eventName,
        channel: channel,
        data: parsedData,
      ));
    }
  }

  Future<void> _subscribeChannels(String socketId) async {
    for (final ch in channels) {
      String? auth;
      if (ch.startsWith('private-') && authorizer != null && socketId.isNotEmpty) {
        auth = await authorizer!(socketId, ch);
        if (auth == null || auth.isEmpty) continue;
      }
      _socket?.sink.add(jsonEncode({
        'event': 'pusher:subscribe',
        'data': {
          'channel': ch,
          'auth': ?auth,
        },
      }));
    }
  }

  void _scheduleReconnect() {
    if (_disposed) return;
    _reconnectTimer?.cancel();
    final delaySeconds = (1 << _reconnectAttempt.clamp(0, 5));
    _reconnectAttempt++;
    _reconnectTimer = Timer(Duration(seconds: delaySeconds), connect);
  }

  void dispose() {
    _disposed = true;
    _reconnectTimer?.cancel();
    _sub?.cancel();
    _socket?.sink.close();
    _controller.close();
  }
}
