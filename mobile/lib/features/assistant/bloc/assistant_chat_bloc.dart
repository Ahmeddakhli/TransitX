import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../../../core/api/api_exception.dart';
import '../data/assistant_repository.dart';

// ── Model ──────────────────────────────────────────────────────────

final class ChatMessage extends Equatable {
  const ChatMessage({required this.text, required this.fromUser});

  final String text;
  final bool fromUser;

  @override
  List<Object?> get props => [text, fromUser];
}

// ── Events ─────────────────────────────────────────────────────────

sealed class AssistantChatEvent extends Equatable {
  const AssistantChatEvent();

  @override
  List<Object?> get props => const [];
}

final class AssistantMessageSent extends AssistantChatEvent {
  const AssistantMessageSent(this.text);

  final String text;

  @override
  List<Object?> get props => [text];
}

// ── States ─────────────────────────────────────────────────────────

final class AssistantChatState extends Equatable {
  const AssistantChatState({
    this.messages = const [],
    this.waiting = false,
    this.conversationId,
    this.error,
  });

  final List<ChatMessage> messages;
  final bool waiting;
  final String? conversationId;
  final String? error;

  AssistantChatState copyWith({
    List<ChatMessage>? messages,
    bool? waiting,
    String? conversationId,
    String? error,
  }) =>
      AssistantChatState(
        messages: messages ?? this.messages,
        waiting: waiting ?? this.waiting,
        conversationId: conversationId ?? this.conversationId,
        error: error,
      );

  @override
  List<Object?> get props => [messages, waiting, conversationId, error];
}

// ── Bloc ───────────────────────────────────────────────────────────

class AssistantChatBloc extends Bloc<AssistantChatEvent, AssistantChatState> {
  AssistantChatBloc({required AssistantRepository repository})
      : _repository = repository,
        super(const AssistantChatState()) {
    on<AssistantMessageSent>(_onMessageSent);
  }

  final AssistantRepository _repository;

  Future<void> _onMessageSent(
    AssistantMessageSent event,
    Emitter<AssistantChatState> emit,
  ) async {
    final text = event.text.trim();
    if (text.isEmpty || state.waiting) {
      return;
    }

    emit(state.copyWith(
      messages: [...state.messages, ChatMessage(text: text, fromUser: true)],
      waiting: true,
    ));

    try {
      final reply = await _repository.chat(
        message: text,
        conversationId: state.conversationId,
      );
      emit(state.copyWith(
        messages: [
          ...state.messages,
          ChatMessage(text: reply.reply, fromUser: false),
        ],
        waiting: false,
        conversationId: reply.conversationId,
      ));
    } on ApiException catch (e) {
      emit(state.copyWith(waiting: false, error: e.message));
    }
  }
}
