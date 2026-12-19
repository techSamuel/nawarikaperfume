<?php

namespace App\Services;

use App\Jobs\SendFacebookCapiEvent;

class FacebookCapiService
{
    /**
     * Send an event to Facebook Conversions API using unified, high-EMQ user_data matching.
     *
     * @param string $eventName Name of the event (e.g. ViewContent, Purchase)
     * @param array $customData Event specific custom data (e.g. value, currency)
     * @param string|null $eventId Optional deduplication ID
     * @param string|null $eventSourceUrl URL where the event happened
     * @return void
     */
    public function sendEvent(string $eventName, array $customData = [], ?string $eventId = null, ?string $eventSourceUrl = null)
    {
        $userData = [];
        if ($eventSourceUrl) {
            $userData['event_source_url'] = $eventSourceUrl;
        }

        SendFacebookCapiEvent::send($eventName, $customData, $userData, $eventId);
    }
}
