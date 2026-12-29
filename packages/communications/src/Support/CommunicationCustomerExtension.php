<?php

namespace Modules\Communications\Support;

use App\Models\Customer;
use App\Support\CustomerExtensions\CustomerExtension;
use Modules\Communications\Models\Conversation;

final class CommunicationCustomerExtension extends CustomerExtension
{
    public function tab(Customer $customer): ?array
    {
        if (auth()->user()?->can('communications.view') !== true) {
            return null;
        }

        $query = Conversation::query()->where('customer_id', $customer->id);

        return [
            'key' => 'communications',
            'label' => 'Comunicazioni',
            'count' => (clone $query)->count(),
            'view' => 'communications::customer-tab',
            'data' => ['conversations' => $query->orderByDesc('last_message_at')->limit(50)->get()],
        ];
    }
}
