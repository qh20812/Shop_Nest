import { Head, usePage } from '@inertiajs/react';

import { ChatWorkspace } from '@/components/chat/ChatWorkspace';
import WorkspaceLayout from '@/components/layout/WorkspaceLayout';
import Header from '@/components/ui/header';
import { useTranslation } from '@/lib/i18n';

type ChatPageProps = {
    initialPartner?: {
        id: number;
        username?: string | null;
        first_name?: string | null;
        last_name?: string | null;
        email?: string | null;
        name?: string;
    } | null;
    initialConversationId?: number | null;
    order?: {
        id: number;
        code: string;
        url: string;
    } | null;
    [key: string]: unknown;
};

export default function SellerChatIndex() {
    const { t } = useTranslation();
    const { initialPartner = null, initialConversationId = null, order = null } = usePage<ChatPageProps>().props;

    return (
        <WorkspaceLayout>
            <Head title={t('Messages')} />

            <Header
                title={t('Messages')}
                breadcrumbs={[
                    { label: t('Seller Dashboard'), href: '/seller/dashboard' },
                    { label: t('Messages'), href: '/seller/chat', active: true },
                ]}
            />

            <ChatWorkspace initialPartner={initialPartner} initialConversationId={initialConversationId} order={order} />
        </WorkspaceLayout>
    );
}
