<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    public function index(Request $request): Response
    {
        $seller = $request->user();

        $partner = null;

        if ($request->filled('user')) {
            $partner = User::query()
                ->whereKey($request->integer('user'))
                ->whereHas('roles', fn ($query) => $query->where('name->en', 'Customer'))
                ->where(function ($query) use ($seller) {
                    $query->whereHas('orders.items.variant.product', fn ($productQuery) => $productQuery->where('seller_id', $seller->id))
                        ->orWhereHas('conversations', fn ($conversationQuery) => $conversationQuery->where('receiver_id', $seller->id))
                        ->orWhereHas('receivedConversations', fn ($conversationQuery) => $conversationQuery->where('user_id', $seller->id));
                })
                ->first(['id', 'username', 'first_name', 'last_name', 'email']);

            if ($partner) {
                $partner = [
                    'id' => (int) $partner->id,
                    'username' => $partner->username,
                    'first_name' => $partner->first_name,
                    'last_name' => $partner->last_name,
                    'email' => $partner->email,
                    'name' => $partner->full_name,
                ];
            }
        }

        $conversation = null;

        if ($request->filled('conversation')) {
            $conversation = Conversation::query()
                ->whereKey($request->integer('conversation'))
                ->where(function ($query) use ($seller) {
                    $query->where('user_id', $seller->id)
                        ->orWhere('receiver_id', $seller->id);
                })
                ->first();
        }

        $order = null;

        if ($request->filled('order')) {
            $order = Order::query()
                ->whereKey($request->integer('order'))
                ->whereHas('items.variant.product', fn ($query) => $query->where('seller_id', $seller->id))
                ->first();

            if ($order) {
                $order = [
                    'id' => (int) $order->getKey(),
                    'code' => $order->order_number,
                    'url' => '/seller/orders/'.$order->getKey(),
                ];
            }
        }

        return Inertia::render('Seller/Chat/Index', [
            'initialPartner' => $partner,
            'initialConversationId' => $conversation?->getKey(),
            'order' => $order,
        ]);
    }
}
