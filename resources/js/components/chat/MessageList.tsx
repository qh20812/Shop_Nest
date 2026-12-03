import { MessagesSquare } from 'lucide-react';
import * as React from 'react';

import { chatDayKey, formatChatDay } from '@/components/chat/chatDate';
import { ChatMessage, type ChatMessageVariant } from '@/components/chat/ChatMessage';
import type { ChatProduct } from '@/components/chat/types';
import { TypingIndicator } from '@/components/chat/TypingIndicator';
import type { OrderAnnouncementModel } from '@/components/commerce/OrderAnnouncementCard';
import { Skeleton } from '@/components/ui/skeleton';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import styles from './chat.module.css';

type MessageListItem = {
    id: number | string;
    variant: ChatMessageVariant;
    content: React.ReactNode;
    timestamp?: string;
    createdAt?: string;
    status?: 'sending' | 'sent' | 'delivered' | 'failed';
    assistantName?: string;
    order?: OrderAnnouncementModel | null;
    products?: ChatProduct[];
};

type MessageListProps = {
    messages: MessageListItem[];
    loading?: boolean;
    typing?: boolean;
    typingLabel?: string;
    emptyTitle?: string;
    emptyDescription?: string;
    showAvatars?: boolean;
    showDateSeparators?: boolean;
    className?: string;
};

export function MessageList({
    messages,
    loading = false,
    typing = false,
    typingLabel,
    emptyTitle,
    emptyDescription,
    showAvatars = true,
    showDateSeparators = false,
    className,
}: MessageListProps) {
    const { t, locale } = useTranslation();
    const resolvedEmptyTitle = emptyTitle ?? t('No messages yet');
    const resolvedEmptyDescription = emptyDescription ?? t('Say hello to start the conversation.');
    const listRef = React.useRef<HTMLDivElement | null>(null);

    React.useEffect(() => {
        const list = listRef.current;

        if (!list) {
            return;
        }

        // Scroll the thread itself. scrollIntoView() also scrolls the page,
        // which makes the mobile keyboard wobble when a message arrives.
        list.scrollTop = list.scrollHeight;
    }, [messages.length, typing]);

    if (loading) {
        return (
            <div className={cx(styles.messageListSkeleton, className)}>
                <Skeleton className={styles.messageListSkeletonIncoming} />
                <Skeleton className={styles.messageListSkeletonOutgoing} />
                <Skeleton className={styles.messageListSkeletonWide} />
            </div>
        );
    }

    if (messages.length === 0 && !typing) {
        return (
            <div className={cx(styles.messagesEmpty, className)}>
                <span className={styles.messagesEmptyIcon}>
                    <MessagesSquare aria-hidden="true" className={styles.headerIconSvg} />
                </span>
                <span className={styles.messagesEmptyTitle}>{resolvedEmptyTitle}</span>
                <span className={styles.messagesEmptyText}>{resolvedEmptyDescription}</span>
            </div>
        );
    }

    return (
        <div ref={listRef} className={cx(styles.messageList, className)}>
            <div className={styles.messageListInner} role="log" aria-live="polite">
                {messages.map((message, index) => {
                    const dayKey = showDateSeparators && message.createdAt ? chatDayKey(message.createdAt) : '';
                    const previousCreatedAt = index > 0 ? messages[index - 1]?.createdAt : undefined;
                    const previousKey = previousCreatedAt ? chatDayKey(previousCreatedAt) : '';
                    const showDay = dayKey !== '' && dayKey !== previousKey;
                    const dayLabel = showDay && message.createdAt ? formatChatDay(message.createdAt, t('Today'), t('Yesterday'), locale) : '';

                    return (
                        <React.Fragment key={message.id}>
                            {showDay ? (
                                <div className={styles.messageDay} role="separator" aria-label={dayLabel}>
                                    <span aria-hidden="true">{dayLabel}</span>
                                </div>
                            ) : null}
                            <ChatMessage
                                variant={message.variant}
                                content={message.content}
                                timestamp={message.timestamp}
                                status={message.status}
                                assistantName={message.assistantName}
                                showAvatar={showAvatars}
                                order={message.order}
                                products={message.products}
                            />
                        </React.Fragment>
                    );
                })}
                {typing ? <TypingIndicator label={typingLabel ?? t('Typing')} /> : null}
            </div>
        </div>
    );
}

export type { MessageListItem, MessageListProps };
export default MessageList;
