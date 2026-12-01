<?php

namespace App\Http\Requests;

use App\Models\RoomBooking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class createRoomBookingRequest extends FormRequest
{
    /**
     * Anlegen: Buchungsrecht; Ändern (PUT bookings/{booking}): Recht an genau dieser Buchung.
     */
    public function authorize(): bool
    {
        if (!auth()->check()) {
            return false;
        }

        $booking = $this->route('booking');

        return $booking instanceof RoomBooking
            ? $this->user()->can('update', $booking)
            : $this->user()->can('create', RoomBooking::class);
    }

    /**
     * Statt einer englischen 403-Seite zurück mit einer verständlichen Meldung.
     */
    protected function failedAuthorization()
    {
        $booking = $this->route('booking');

        throw new HttpResponseException(redirect()->back()->withInput()->with([
            'type'    => 'warning',
            'Meldung' => $booking instanceof RoomBooking
                ? 'Diese Buchung kannst du nicht ändern – das dürfen nur die buchende Person und die Raumverwaltung.'
                : 'Du hast keine Berechtigung, Räume zu buchen. Bitte wende dich an die Schulleitung oder die Raumverwaltung.',
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'room_id' => ['required', 'exists:rooms,id'],
            'weekdays' => ['array', 'min:1', 'max:7'],
            'weekdays.*' => ['integer', 'min:0', 'max:6'], // 0 = Sonntag wie Carbon::dayOfWeek
            'weekday' => ['integer', 'min:0', 'max:6'],
            'start'  => ['required', 'date_format:H:i,H:i:s', 'before:end'],
            'end'  => ['required', 'date_format:H:i,H:i:s', 'after:start'],
            'name' => ['required', 'string', 'max:60'],
            'week' => ['nullable', 'string'],
            'is_recurring' => ['boolean'],
            'booking_date' => ['nullable', 'date', 'required_if:is_recurring,0'],
            'colliding_booking_id' => ['nullable', 'integer', 'exists:room_bookings,id'],
            'ueberschreibe_wiederkehrend' => ['nullable', 'boolean'],
            'unbefristet_bestaetigt' => ['nullable', 'boolean'],
            'schnellbuchung' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'start.before' => 'Der Beginn muss vor dem Ende liegen.',
            'end.after' => 'Das Ende muss nach dem Beginn liegen.',
            'booking_date.required_if' => 'Bitte ein Datum für den Einzeltermin wählen.',
            'weekdays.min' => 'Bitte mindestens einen Wochentag wählen.',
            'name.required' => 'Bitte eine Bezeichnung eingeben.',
        ];
    }
}
