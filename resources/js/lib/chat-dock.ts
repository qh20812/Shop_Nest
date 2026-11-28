import type { OrderAnnouncementModel } from '@/components/commerce/OrderAnnouncementCard';

export type ChatDockTarget = {
    requestId?: number;
    tab?: 'messages' | 'assistant';
    partnerId?: number | null;
    partnerName?: string | null;
    conversationId?: number | null;
    order?: OrderAnnouncementModel | null;
};

type ChatDockListener = (target: ChatDockTarget) => void;

let pendingTarget: ChatDockTarget | null = null;
let requestCounter = 0;
const listeners = new Set<ChatDockListener>();

export function openChatDock(target: ChatDockTarget = {}): void {
    const nextTarget: ChatDockTarget = { ...target, requestId: ++requestCounter };
    pendingTarget = nextTarget;
    listeners.forEach((listener) => listener(nextTarget));
}

export function consumeChatDockTarget(): ChatDockTarget | null {
    const target = pendingTarget;
    pendingTarget = null;

    return target;
}

export function subscribeChatDock(listener: ChatDockListener): () => void {
    listeners.add(listener);

    return () => {
        listeners.delete(listener);
    };
}
