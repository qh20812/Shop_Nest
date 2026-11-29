import { Link } from '@inertiajs/react';
import { Check, MessagesSquare, ReceiptText } from 'lucide-react';
import * as React from 'react';

import { ChatComposer } from '@/components/chat/ChatComposer';
import { ChatHeader } from '@/components/chat/ChatHeader';
import { ConversationList } from '@/components/chat/ConversationList';
import { MessageList } from '@/components/chat/MessageList';
import type { ChatConversationModel, ChatMessageModel } from '@/components/chat/types';
import type { OrderAnnouncementModel } from '@/components/commerce/OrderAnnouncementCard';
import { Alert } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { FormField } from '@/components/ui/form-field';
import { SearchInput } from '@/components/ui/search-input';
import { Skeleton } from '@/components/ui/skeleton';
import Textarea from '@/components/ui/textarea';
import { formatChatTimestamp, formatConversationTimestamp, useChatConversations, type ChatUser } from '@/hooks/useChatConversations';
import { cx } from '@/lib/cx';
import { useTranslation } from '@/lib/i18n';

import styles from './chat.module.css';

type ChatWorkspaceProps = {
    variant?: 'page' | 'dock';
    initialPartner?: ChatUser | null;
    initialConversationId?: number | null;
    requestId?: number;
    conversations?: ChatConversationModel[];
    activeId?: number | null;
    onSelect?: (id: number) => void;
    order?: OrderAnnouncementModel | null;
    className?: string;
};

export function ChatWorkspace({
    variant = 'page',
    initialPartner = null,
    initialConversationId = null,
    requestId = 0,
    order,
    className,
}: ChatWorkspaceProps) {
    const { t, locale } = useTranslation();
    const {
        currentUserId,
        conversations,
        activeConversation,
        activeId,
        selectConversation,
        clearActive,
        loading,
        refreshing,
        error,
        refresh,
        sendMessage,
        sending,
        sendError,
        clearSendError,
        searchUsers,
        createConversation,
    } = useChatConversations();

    const [query, setQuery] = React.useState('');
    const [draft, setDraft] = React.useState('');
    const [composeOpen, setComposeOpen] = React.useState(false);
    const [composeQuery, setComposeQuery] = React.useState('');
    const [composeResults, setComposeResults] = React.useState<ChatUser[]>([]);
    const [composeSelected, setComposeSelected] = React.useState<ChatUser | null>(null);
    const [composeMessage, setComposeMessage] = React.useState('');
    const [composeSearching, setComposeSearching] = React.useState(false);
    const [draftPartner, setDraftPartner] = React.useState<ChatUser | null>(initialPartner);
    const [pendingMessage, setPendingMessage] = React.useState<{ content: string; createdAt: string } | null>(null);
    const [now, setNow] = React.useState<number | null>(null);
    const handledTargetRef = React.useRef<string | null>(null);

    React.useEffect(() => {
        setNow(Date.now());
    }, []);

    React.useEffect(() => {
        setDraft('');
        clearSendError();
        setPendingMessage(null);
    }, [activeId, clearSendError]);

    React.useEffect(() => {
        if (!composeOpen) {
            return;
        }

        const term = composeQuery.trim();

        if (term === '') {
            setComposeResults([]);
            return;
        }

        let active = true;
        setComposeSearching(true);

        const timer = window.setTimeout(() => {
            searchUsers(term)
                .then((users) => {
                    if (active) {
                        setComposeResults(users);
                    }
                })
                .catch(() => {
                    if (active) {
                        setComposeResults([]);
                    }
                })
                .finally(() => {
                    if (active) {
                        setComposeSearching(false);
                    }
                });
        }, 350);

        return () => {
            active = false;
            window.clearTimeout(timer);
        };
    }, [composeOpen, composeQuery, searchUsers]);

    /**
     * Presence is derived from the partner's last activity. The server sends a
     * pre-formatted Vietnamese label; it is only the pre-mount fallback so the
     * first client paint matches the server one.
     */
    const resolvePresence = (status?: string | null, lastActivityAt?: string | null) => {
        if (now === null) {
            return { online: status === 'Đang trực tuyến', label: status ?? t('Offline') };
        }

        const timestamp = lastActivityAt ? new Date(lastActivityAt).getTime() : Number.NaN;

        if (!Number.isFinite(timestamp)) {
            return { online: false, label: t('Offline') };
        }

        const minutes = Math.round((now - timestamp) / 60000);

        if (minutes < 5) {
            return { online: true, label: t('Online now') };
        }

        const relative = new Intl.RelativeTimeFormat(locale === 'vi' ? 'vi' : 'en', { numeric: 'auto' });
        const time =
            minutes < 60
                ? relative.format(-minutes, 'minute')
                : minutes < 1440
                  ? relative.format(-Math.round(minutes / 60), 'hour')
                  : relative.format(-Math.round(minutes / 1440), 'day');

        return { online: false, label: t('Active :time', { time }) };
    };

    const targetKey = `${requestId}:${initialConversationId ?? ''}:${initialPartner?.id ?? ''}`;

    React.useEffect(() => {
        if (loading || (!initialConversationId && !initialPartner) || handledTargetRef.current === targetKey) {
            return;
        }

        const existing =
            (initialConversationId ? conversations.find((conversation) => conversation.id === initialConversationId) : null) ??
            (initialPartner?.id ? conversations.find((conversation) => conversation.partnerId === initialPartner.id) : null);

        handledTargetRef.current = targetKey;

        if (existing) {
            setDraftPartner(null);
            selectConversation(existing.id);

            return;
        }

        if (initialPartner) {
            setDraftPartner(initialPartner);
        }
    }, [conversations, initialConversationId, initialPartner, loading, requestId, selectConversation, targetKey]);

    const filteredConversations = conversations.filter((conversation) => {
        const term = query.trim().toLowerCase();

        if (term === '') {
            return true;
        }

        return conversation.partnerName.toLowerCase().includes(term) || conversation.lastMessagePreview.toLowerCase().includes(term);
    });

    const listItems = filteredConversations.map((conversation) => ({
        id: conversation.id,
        name: conversation.partnerName,
        preview: conversation.lastMessagePreview,
        timestamp: formatConversationTimestamp(conversation.lastMessageAt),
        unreadCount: conversation.unreadCount,
        online: resolvePresence(conversation.partnerStatus, conversation.partnerLastActivityAt).online,
    }));

    const messageItems = [
        ...(activeConversation?.messages ?? []).map((message: ChatMessageModel) => ({
            id: message.id,
            variant: message.senderId === currentUserId ? ('outgoing' as const) : ('incoming' as const),
            content: message.content,
            timestamp: formatChatTimestamp(message.createdAt),
            createdAt: message.createdAt,
        })),
        ...(pendingMessage
            ? [
                  {
                      id: 'pending',
                      variant: 'outgoing' as const,
                      content: pendingMessage.content,
                      timestamp: formatChatTimestamp(pendingMessage.createdAt),
                      createdAt: pendingMessage.createdAt,
                      status: 'sending' as const,
                  },
              ]
            : []),
    ];

    const draftPartnerName = draftPartner
        ? (draftPartner.name ??
          ([draftPartner.first_name, draftPartner.last_name].filter(Boolean).join(' ') || draftPartner.username || draftPartner.email || ''))
        : '';
    const threadName = activeConversation?.partnerName ?? draftPartnerName;
    const threadPresence = activeConversation
        ? resolvePresence(activeConversation.partnerStatus, activeConversation.partnerLastActivityAt)
        : { online: false, label: t('Start a conversation') };
    const threadStatus = threadPresence.label;
    const hasThread = Boolean(activeConversation || draftPartner);

    const handleSend = async () => {
        const content = draft.trim();

        if (content === '' || sending) {
            return;
        }

        setPendingMessage({ content, createdAt: new Date().toISOString() });

        if (!activeConversation && draftPartner) {
            const id = await createConversation(draftPartner.id, draft);
            setPendingMessage(null);

            if (id) {
                setDraftPartner(null);
                setDraft((current) => (current.trim() === content ? '' : current));
            }

            return;
        }

        const sent = await sendMessage(draft);
        setPendingMessage(null);

        if (sent) {
            setDraft((current) => (current.trim() === content ? '' : current));
        }
    };

    const handleBack = () => {
        clearActive();
        setDraftPartner(null);
    };

    const resetCompose = () => {
        setComposeOpen(false);
        setComposeQuery('');
        setComposeResults([]);
        setComposeSelected(null);
        setComposeMessage('');
    };

    const handleCreateConversation = async (event: React.FormEvent) => {
        event.preventDefault();

        if (!composeSelected || composeMessage.trim() === '') {
            return;
        }

        const id = await createConversation(composeSelected.id, composeMessage);

        if (id) {
            resetCompose();
        }
    };

    const threadContent = hasThread ? (
        <>
            <ChatHeader variant="shop" title={threadName} subtitle={threadStatus} online={threadPresence.online} onBack={handleBack} />

            {order ? (
                <div className={styles.dockOrder}>
                    <ReceiptText aria-hidden="true" />
                    <span>{order.code}</span>
                    <Link href={order.url ?? `/user/orders/${order.id}`}>{t('View order details')}</Link>
                </div>
            ) : null}

            <MessageList
                messages={messageItems}
                loading={loading && !activeConversation}
                showDateSeparators
                emptyTitle={t('Start a conversation')}
                emptyDescription={t('Send your first message to :name.', { name: threadName })}
                showAvatars={false}
            />

            {sendError ? (
                <div className={styles.workspaceAlert}>
                    <Alert tone="danger" title={t('Could not send the message')} description={sendError} onDismiss={clearSendError} />
                </div>
            ) : null}

            <ChatComposer
                value={draft}
                onChange={setDraft}
                onSend={handleSend}
                loading={sending}
                placeholder={t('Type a message to :name...', { name: threadName })}
            />
        </>
    ) : (
        <div className={styles.workspaceEmpty}>
            {loading ? (
                <>
                    <Skeleton className={styles.workspaceEmptySkeletonTitle} />
                    <Skeleton className={styles.workspaceEmptySkeletonText} />
                </>
            ) : (
                <>
                    <span className={styles.workspaceEmptyIcon}>
                        <MessagesSquare aria-hidden="true" className={styles.workspaceEmptyGlyph} />
                    </span>
                    <span className={styles.workspaceEmptyTitle}>{t('Choose a conversation')}</span>
                    <span className={styles.workspaceEmptyText}>{t('Choose a conversation on the left, or start a new one.')}</span>
                    <Button variant="secondary" size="sm" onClick={() => setComposeOpen(true)}>
                        {t('Start a conversation')}
                    </Button>
                </>
            )}
        </div>
    );

    return (
        <div className={cx(styles.workspace, variant === 'page' && styles.workspacePage, variant === 'dock' && styles.workspaceDock, className)}>
            {variant === 'dock' ? (
                hasThread ? (
                    <section className={styles.dockThread} aria-label={t('Messages')}>
                        {threadContent}
                    </section>
                ) : (
                    <ConversationList
                        conversations={listItems}
                        activeId={activeId}
                        onSelect={(id) => {
                            setDraftPartner(null);
                            selectConversation(id);
                        }}
                        query={query}
                        onQueryChange={setQuery}
                        loading={loading || refreshing}
                        error={error}
                        onRefresh={refresh}
                        onCompose={() => setComposeOpen(true)}
                        className={styles.dockList}
                    />
                )
            ) : (
                <div className={styles.workspaceGrid}>
                    <ConversationList
                        conversations={listItems}
                        activeId={activeId}
                        onSelect={(id) => {
                            setDraftPartner(null);
                            selectConversation(id);
                        }}
                        query={query}
                        onQueryChange={setQuery}
                        loading={loading || refreshing}
                        error={error}
                        onRefresh={refresh}
                        onCompose={() => setComposeOpen(true)}
                        className={cx(hasThread ? styles.listHidden : undefined)}
                    />

                    <section className={cx(styles.workspaceThread, hasThread ? undefined : styles.threadHidden)} aria-label={t('Messages')}>
                        {threadContent}
                    </section>
                </div>
            )}

            <Dialog
                open={composeOpen}
                onOpenChange={(open) => {
                    if (!open) {
                        resetCompose();
                    } else {
                        setComposeOpen(true);
                    }
                }}
                title={t('Start a conversation')}
                description={t('Find the shop or seller you want to contact.')}
                size="lg"
            >
                <form onSubmit={handleCreateConversation} className={styles.composeForm}>
                    <SearchInput
                        value={composeQuery}
                        onChange={(event) => setComposeQuery(event.target.value)}
                        placeholder={t('Search by name or username...')}
                        loading={composeSearching}
                        aria-label={t('Search people to chat with')}
                    />

                    <div className={styles.composeResults}>
                        {composeResults.length === 0 ? (
                            <span className={styles.composeEmpty}>
                                {composeQuery.trim() === '' ? t('Type a shop name or username to search.') : t('No matching people found.')}
                            </span>
                        ) : (
                            composeResults.map((user) => {
                                const selected = composeSelected?.id === user.id;
                                const name =
                                    user.name ??
                                    ([user.first_name, user.last_name].filter(Boolean).join(' ') ||
                                        user.username ||
                                        user.email ||
                                        t('User #:id', { id: user.id }));

                                return (
                                    <button
                                        key={user.id}
                                        type="button"
                                        onClick={() => setComposeSelected(user)}
                                        className={styles.composeResult}
                                        data-selected={selected ? 'true' : undefined}
                                    >
                                        <span className={styles.composeResultBody}>
                                            <span className={styles.composeResultName}>{name}</span>
                                            {user.username ? <span className={styles.composeResultHandle}>@{user.username}</span> : null}
                                        </span>
                                        {selected ? <Check aria-hidden="true" className={styles.composeCheck} /> : null}
                                    </button>
                                );
                            })
                        )}
                    </div>

                    <FormField label={t('First message')} required>
                        <Textarea
                            value={composeMessage}
                            onChange={(event) => setComposeMessage(event.target.value)}
                            rows={3}
                            maxLength={500}
                            counter
                            placeholder={t('Hi, I would like to ask about a product...')}
                        />
                    </FormField>

                    {sendError ? <Alert tone="danger" title={t('Could not start the conversation')} description={sendError} /> : null}

                    <div className={styles.composeActions}>
                        <Button type="button" variant="secondary" onClick={resetCompose}>
                            {t('Cancel')}
                        </Button>
                        <Button type="submit" loading={sending} disabled={!composeSelected || composeMessage.trim() === ''}>
                            {t('Send message')}
                        </Button>
                    </div>
                </form>
            </Dialog>
        </div>
    );
}

export type { ChatWorkspaceProps };
export default ChatWorkspace;
