export interface AssistantCitationDto {
    type: string;
    id: string | number;
    label: string;
    value: string;
}

export interface AiMessageDto {
    id: number;
    role: string;
    content: string;
    citations: AssistantCitationDto[];
    model: string | null;
}

export interface AiConversationDto {
    id: number;
    title: string;
    last_message_at: string | null;
    messages: AiMessageDto[];
}
