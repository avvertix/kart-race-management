<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\Participant;
use App\Models\PaymentChannelType;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Component;

class ChangeParticipantPaymentChannel extends Component
{
    #[Locked]
    public Participant $participant;

    #[Validate()]
    public ?int $paymentChannel;

    public function mount(Participant $participant): void
    {
        $this->participant = $participant;
        $this->paymentChannel = $participant->payment_channel?->value;
    }

    public function confirmPayment(): void
    {
        if ($this->participant->payment_confirmed_at !== null) {
            return;
        }

        $this->participant->confirmPayment();
    }

    public function cancelPaymentConfirmation(): void
    {
        $this->participant->cancelPaymentConfirmation();
    }

    public function updated($name, $value): void
    {
        $this->validate();

        $channel = blank($value) ? null : PaymentChannelType::from((int) $value);

        $this->participant->update([
            'payment_channel' => $channel,
        ]);

        // Cash and card are paid on the spot, so choosing them confirms the payment
        if (in_array($channel, [PaymentChannelType::CASH, PaymentChannelType::CREDIT_CARD], true)
            && $this->participant->payment_confirmed_at === null) {
            $this->participant->confirmPayment();
        }
    }

    public function render(): View
    {
        return view('livewire.change-participant-payment-channel');
    }

    protected function rules(): array
    {
        return [
            'paymentChannel' => ['nullable', Rule::enum(PaymentChannelType::class)],
        ];
    }
}
