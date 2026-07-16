import '../../../core/api/api_client.dart';

/// One assistant exchange: the reply plus the conversation to continue.
class AssistantReply {
  const AssistantReply({required this.reply, required this.conversationId});

  final String reply;
  final String conversationId;
}

/// `POST /assistant/chat` — the AI booking assistant.
class AssistantRepository {
  AssistantRepository({required ApiClient api}) : _api = api;

  final ApiClient _api;

  Future<AssistantReply> chat({
    required String message,
    String? conversationId,
  }) async {
    final data = await _api.post('/assistant/chat', body: {
      'message': message,
      if (conversationId != null) 'conversation_id': conversationId,
    }) as Map<String, dynamic>;

    return AssistantReply(
      reply: data['reply'] as String? ?? '',
      conversationId: data['conversation_id'] as String? ?? '',
    );
  }
}
