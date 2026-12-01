<?php

namespace Comhon\Calendar\Http\Resources;

use Comhon\Calendar\Models\EventParticipant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin EventParticipant
 */
class EventParticipantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request)
    {
        return [
            'participant_id' => $this->participant_id,
            'event_id' => $this->event_id,
            'accepted' => $this->accepted,
            'accept_choice_at' => $this->accept_choice_at,
        ];
    }
}
