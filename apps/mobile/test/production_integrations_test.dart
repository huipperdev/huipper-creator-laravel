import 'dart:async';
import 'dart:convert';
import 'package:creator_platform/core/realtime/reverb_socket_client.dart';
import 'package:creator_platform/features/auth/auth_controller.dart';
import 'package:creator_platform/features/communication/mobile_rtc_stage_screen.dart';
import 'package:creator_platform/features/content/story_viewer_screen.dart';
import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:web_socket_channel/web_socket_channel.dart';

class _FakeWebSocketSink implements WebSocketSink {
  final List<dynamic> sent = [];
  final _done = Completer<void>();

  @override
  void add(dynamic data) => sent.add(data);

  @override
  void addError(Object error, [StackTrace? stackTrace]) {}

  @override
  Future<dynamic> addStream(Stream<dynamic> stream) => stream.forEach(sent.add);

  @override
  Future<void> close([int? closeCode, String? closeReason]) async {
    if (!_done.isCompleted) _done.complete();
  }

  @override
  Future<void> get done => _done.future;
}

class _FakeWebSocketChannel implements WebSocketChannel {
  final incoming = StreamController<dynamic>.broadcast();
  final fakeSink = _FakeWebSocketSink();

  @override
  Stream<dynamic> get stream => incoming.stream;

  @override
  WebSocketSink get sink => fakeSink;

  @override
  int? get closeCode => null;

  @override
  String? get closeReason => null;

  @override
  String? get protocol => null;

  @override
  Future<void> get ready => Future<void>.value();

  @override
  dynamic noSuchMethod(Invocation invocation) => super.noSuchMethod(invocation);
}

void main() {
  test('ReverbSocketClient authenticates private channel and parses broadcast events', () async {
    final fakeChannel = _FakeWebSocketChannel();
    final client = ReverbSocketClient(
      wsUri: Uri.parse('ws://127.0.0.1:8080/app/testkey'),
      channels: const ['private-user.01TESTUSER'],
      authorizer: (socketId, channel) async => 'auth_token:$socketId:$channel',
      channelFactory: (_) => fakeChannel,
    );

    final received = <ReverbEvent>[];
    final sub = client.events.listen(received.add);
    client.connect();

    fakeChannel.incoming.add(jsonEncode({
      'event': 'pusher:connection_established',
      'data': jsonEncode({'socket_id': '123.456'}),
    }));

    await Future<void>.delayed(const Duration(milliseconds: 20));
    expect(fakeChannel.fakeSink.sent.length, 1);
    final subscribeFrame = jsonDecode(fakeChannel.fakeSink.sent.first as String) as Map<String, dynamic>;
    expect(subscribeFrame['event'], 'pusher:subscribe');
    expect((subscribeFrame['data'] as Map)['auth'], 'auth_token:123.456:private-user.01TESTUSER');

    fakeChannel.incoming.add(jsonEncode({
      'event': 'messaging.message_received',
      'channel': 'private-user.01TESTUSER',
      'data': jsonEncode({'conversationPublicId': '01CONV', 'body': 'Hi from Reverb!'}),
    }));

    await Future<void>.delayed(const Duration(milliseconds: 20));
    expect(received.length, 1);
    expect(received.first.eventName, 'messaging.message_received');
    expect(received.first.data['body'], 'Hi from Reverb!');

    await sub.cancel();
    client.dispose();
    await fakeChannel.incoming.close();
  });

  testWidgets('MobileRtcStageScreen joins sandbox channel and renders publisher controls', (tester) async {
    await tester.pumpWidget(
      const ProviderScope(
        child: MaterialApp(
          home: MobileRtcStageScreen(
            title: 'Live Studio Q&A',
            livePublicId: '01LIVE',
            credentials: RtcSessionCredentials(
              appId: 'agora_sandbox_app',
              channelName: 'live_01live',
              rtcToken: '007sandbox_token',
              uid: '01CREATOR',
              role: 'publisher',
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Live Studio Q&A'), findsOneWidget);
    expect(find.textContaining('Channel: live_01live'), findsOneWidget);
    expect(find.textContaining('sandbox_connected'), findsOneWidget);
    expect(find.byIcon(Icons.mic), findsOneWidget);
    expect(find.byIcon(Icons.chat_outlined), findsOneWidget);
  });

  testWidgets('StoryViewerScreen renders caption and story DM reply bar', (tester) async {
    String? repliedStory;
    String? repliedBody;

    await tester.pumpWidget(
      MaterialApp(
        home: StoryViewerScreen(
          stories: const [
            StorySlideItem(
              publicId: '01STORYTEST',
              creatorUsername: 'nabila_beats',
              caption: 'Studio sneak peek!',
              accessMode: 'public_free',
            ),
          ],
          onStoryReply: (id, body) async {
            repliedStory = id;
            repliedBody = body;
          },
        ),
      ),
    );
    await tester.pump();

    expect(find.text('Studio sneak peek!'), findsOneWidget);
    await tester.enterText(find.byType(TextField), 'Love this!');
    await tester.tap(find.byIcon(Icons.send));
    await tester.pump();

    expect(repliedStory, '01STORYTEST');
    expect(repliedBody, 'Love this!');
  });

  test('ThemeModeController maps server preferences to ThemeMode', () {
    final container = ProviderContainer();
    addTearDown(container.dispose);

    expect(container.read(themeModeControllerProvider), ThemeMode.system);
    container.read(themeModeControllerProvider.notifier).setFromPreference('dark');
    expect(container.read(themeModeControllerProvider), ThemeMode.dark);
    container.read(themeModeControllerProvider.notifier).setFromPreference('light');
    expect(container.read(themeModeControllerProvider), ThemeMode.light);
  });
}
