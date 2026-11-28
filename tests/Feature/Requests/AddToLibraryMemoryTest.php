<?php

namespace Tests\Feature\Requests;

use App\Models\Client;
use App\Models\Host;
use App\Models\LibraryItem;
use App\Models\MediaRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Add to library?" starts the way the host last left it, on every
 * suggestion, across launches, until they change it.
 */
class AddToLibraryMemoryTest extends TestCase
{
    use RefreshDatabase;

    private Client $me;

    private Client $friend;

    protected function setUp(): void
    {
        parent::setUp();
        $library = Host::factory()->create();
        $this->me = Client::factory()->host()->create(['host_id' => $library->id]);
        $this->friend = Client::factory()->create(['host_id' => $library->id]);
    }

    private function suggest(string $title): MediaRequest
    {
        return MediaRequest::factory()->create(['host_id' => $this->me->host_id, 'client_id' => $this->friend->id,
            'title' => $title, 'status' => 'pending', 'notes' => null]);
    }

    private function asHost(): static
    {
        return $this->withSession(['client_id' => $this->me->id]);
    }

    private function box(): string
    {
        preg_match('/<checkbox name="add" checked="(true|false)"/', $this->asHost()->get('/host/requests.ham')->getContent(), $m);

        return $m[1] ?? 'missing';
    }

    public function test_it_starts_ticked(): void
    {
        $this->suggest('Dune');

        $this->assertSame('true', $this->box());
        $this->assertTrue($this->me->fresh()->add_to_library_default);
    }

    public function test_unticked_once_it_stays_unticked_for_later_suggestions(): void
    {
        $first = $this->suggest('Dune');
        $this->suggest('Heat');

        $this->asHost()->post("/host/requests/{$first->id}/fulfill", ['add_sent' => '1'])->assertOk();

        $this->assertSame(0, LibraryItem::count(), 'the unticked answer itself left the library alone');
        $this->assertFalse($this->me->fresh()->add_to_library_default);
        $this->assertSame('false', $this->box());
        // A new suggestion arriving later starts unticked too.
        $this->suggest('Alien');
        $this->assertSame('false', $this->box());
    }

    public function test_ticked_again_it_stays_ticked(): void
    {
        $this->me->forceFill(['add_to_library_default' => false])->save();
        $s = $this->suggest('Dune');
        $this->suggest('Heat');

        $this->asHost()->post("/host/requests/{$s->id}/fulfill", ['add_sent' => '1', 'add' => 'true'])->assertOk();

        $this->assertTrue($this->me->fresh()->add_to_library_default);
        $this->assertSame('true', $this->box());
    }

    public function test_in_progress_and_declined_remember_it_too(): void
    {
        $a = $this->suggest('Dune');
        $b = $this->suggest('Heat');

        $this->asHost()->post("/host/requests/{$a->id}/up-next", ['add_sent' => '1', 'add' => 'false'])->assertOk();
        $this->assertFalse($this->me->fresh()->add_to_library_default);

        $this->asHost()->post("/host/requests/{$b->id}/decline", ['add_sent' => '1', 'add' => 'on'])->assertOk();
        $this->assertTrue($this->me->fresh()->add_to_library_default);
    }

    public function test_the_answered_row_shows_the_new_state(): void
    {
        $s = $this->suggest('Dune');

        $this->asHost()->post("/host/requests/{$s->id}/up-next", ['add_sent' => '1', 'add' => '0'])->assertOk()
            ->assertSee('<checkbox name="add" checked="false"', false);
    }

    public function test_a_post_without_the_form_changes_nothing(): void
    {
        $this->me->forceFill(['add_to_library_default' => false])->save();
        $s = $this->suggest('Dune');

        $this->asHost()->post("/host/requests/{$s->id}/fulfill")->assertOk();

        $this->assertFalse($this->me->fresh()->add_to_library_default);
    }

    public function test_a_refused_reply_changes_nothing(): void
    {
        $s = $this->suggest('Dune');

        $this->asHost()->post("/host/requests/{$s->id}/fulfill", ['add_sent' => '1', 'reply' => str_repeat('x', 501)])->assertOk();

        $this->assertTrue($this->me->fresh()->add_to_library_default);
    }

    public function test_tbw_and_a_friends_history_start_the_same_way(): void
    {
        $this->me->forceFill(['add_to_library_default' => false])->save();
        $this->suggest('Dune');

        $this->asHost()->get('/host/tbw.ham')->assertSee('<checkbox name="add" checked="false"', false);
        $this->asHost()->get("/host/clients/{$this->friend->id}.ham")->assertSee('<checkbox name="add" checked="false"', false);
    }
}
