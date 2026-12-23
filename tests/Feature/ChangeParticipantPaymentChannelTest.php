<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Data\RegistrationCostData;
use App\Livewire\ChangeParticipantPaymentChannel;
use App\Models\Participant;
use App\Models\Race;
use Livewire\Livewire;
use Plannr\Laravel\FastRefreshDatabase\Traits\FastRefreshDatabase;
use Tests\TestCase;

class ChangeParticipantPaymentChannelTest extends TestCase
{
    use FastRefreshDatabase;

    public function test_confirming_twice_keeps_the_first_confirmation(): void
    {
        $participant = $this->createParticipant();

        $component = Livewire::test(ChangeParticipantPaymentChannel::class, ['participant' => $participant])
            ->call('confirmPayment');

        $confirmedAt = $participant->fresh()->payment_confirmed_at;

        $this->travel(1)->hours();

        $component->call('confirmPayment')->assertSee('Remove confirmation');

        $participant->refresh();
        $this->assertTrue($confirmedAt->equalTo($participant->payment_confirmed_at));
        $this->assertSame(11000, $participant->payment_confirmed_amount);
    }

    public function test_removing_the_confirmation_clears_it(): void
    {
        $participant = $this->createParticipant();
        $participant->confirmPayment();

        Livewire::test(ChangeParticipantPaymentChannel::class, ['participant' => $participant])
            ->call('cancelPaymentConfirmation')
            ->assertSee('Confirm payment');

        $participant->refresh();
        $this->assertNull($participant->payment_confirmed_at);
        $this->assertNull($participant->payment_confirmed_amount);
    }

    private function createParticipant(): Participant
    {
        $race = Race::factory()->create();

        return Participant::factory()->for($race)->recycle($race->championship)->category()
            ->create(['cost' => new RegistrationCostData(registration_cost: 11000)]);
    }
}
