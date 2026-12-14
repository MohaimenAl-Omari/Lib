<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_receive_401_without_library_data_and_student_cannot_change_rules(): void
    {
        $this->get('/api/loans/mine')->assertUnauthorized();
        $this->postJson('/api/loans', ['barcode' => 'CODE'])->assertUnauthorized();
        $this->actingAs($this->member())->putJson('/api/admin/rules', [])->assertForbidden();
        $this->getJson('/api/admin/audit')->assertForbidden();
    }

    public function test_catalog_filters_availability_and_renders_title_pages(): void
    {
        $id = $this->copy('B-1');
        $this->copy('EQ-1', 'equipment', 'Camera');
        $this->actingAs($this->member())->getJson('/api/catalog?q=cATALOG&author=author&subject=testing&type=book&available=1')
            ->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.available_count', 1);
        $this->get('/catalog')->assertOk()->assertSee('Browse the catalog');
        $this->get("/catalog/$id")->assertOk()->assertSee('1 of 1 copies available');
    }

    public function test_catalog_barcode_search_and_checkout_link_show_current_copy_status(): void
    {
        $title = $this->copy('COPY-FLOW');
        $this->actingAs($this->member())->get('/catalog?q=copy-flow')
            ->assertOk()->assertSee('View copies for Catalog title');
        $this->get("/catalog/$title")->assertSee('Check out COPY-FLOW');
        $this->post('/loans', ['barcode' => 'COPY-FLOW'])->assertRedirect(route('loans'));
        $this->get(route('loans'))->assertSee('COPY-FLOW');
        $this->get("/catalog/$title")->assertSee('On loan')->assertDontSee('Check out COPY-FLOW');
    }

    public function test_barcode_return_and_exact_72_hour_handoff_never_duplicate_notices(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(12, 0));
        $title = $this->copy('BOOK-01');
        $borrower = $this->member();
        $first = $this->member();
        $next = $this->member();
        $desk = $this->member('librarian');

        $loan = $this->actingAs($borrower)->postJson('/api/loans', ['barcode' => 'BOOK-01'])->assertCreated()->json();
        $this->actingAs($first)->postJson('/api/loans', ['barcode' => 'BOOK-01'])->assertConflict();
        $hold = $this->postJson('/api/holds', ['title_id' => $title])->assertCreated()->assertJsonPath('position', 1)->json();
        $nextHold = $this->actingAs($next)->postJson('/api/holds', ['title_id' => $title])->assertCreated()->assertJsonPath('position', 2)->json();
        $this->postJson('/api/holds/'.$hold['id'].'/collect')->assertNotFound();
        $this->postJson('/api/loans/'.$loan['id'].'/renew')->assertNotFound();
        $this->actingAs($borrower)->postJson('/api/loans/'.$loan['id'].'/renew')->assertConflict();
        $this->postJson('/api/loans/'.$loan['id'].'/return')->assertForbidden();

        $this->actingAs($desk)->postJson('/api/loans/return-barcode', ['barcode' => 'BOOK-01'])->assertOk();
        $this->assertDatabaseHas('holds', ['id' => $hold['id'], 'status' => 'ready']);
        $this->travel(71)->hours();
        $this->artisan('library:expire-holds')->assertSuccessful();
        $this->assertDatabaseHas('holds', ['id' => $hold['id'], 'status' => 'ready']);
        $this->travel(1)->hour();
        $this->artisan('library:expire-holds')->assertSuccessful();
        $this->artisan('library:expire-holds')->assertSuccessful();
        $this->assertDatabaseHas('holds', ['id' => $hold['id'], 'status' => 'expired']);
        $this->assertDatabaseHas('holds', ['id' => $nextHold['id'], 'status' => 'ready']);
        $this->assertDatabaseCount('library_notices', 2);

        $this->actingAs($next)->postJson('/api/holds/'.$nextHold['id'].'/collect')->assertCreated()->assertJsonPath('user_id', $next->id);
        $this->assertDatabaseHas('holds', ['id' => $nextHold['id'], 'status' => 'collected']);
        $this->assertDatabaseCount('loans', 2);
    }

    public function test_limit_and_future_rule_edits_preserve_existing_terms(): void
    {
        $this->copy('FIRST');
        $this->copy('SECOND', 'book', 'Second');
        $student = $this->member();
        $loan = $this->actingAs($student)->postJson('/api/loans', ['barcode' => 'FIRST'])->assertCreated()->assertJsonPath('days', 14)->json();
        $this->actingAs($this->member('librarian'))->putJson('/api/admin/rules', [
            'role' => 'student', 'type' => 'book', 'days' => 21, 'renewals' => 1, 'max_open' => 5, 'fine_fils' => 250,
        ])->assertOk();
        $this->actingAs($student)->postJson('/api/loans', ['barcode' => 'SECOND'])->assertCreated()->assertJsonPath('days', 21);
        for ($renewal = 1; $renewal <= 3; $renewal++) {
            $this->postJson('/api/loans/'.$loan['id'].'/renew')->assertOk()->assertJsonPath('renewals', $renewal);
        }
        $this->postJson('/api/loans/'.$loan['id'].'/renew')->assertConflict();
    }

    public function test_fines_count_library_calendar_days_and_block_only_above_threshold(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(20, 0));
        $this->copy('LATE');
        $this->copy('ANOTHER', 'book', 'Another');
        $this->copy('THIRD', 'book', 'Third');
        $student = $this->member();
        $loan = $this->actingAs($student)->postJson('/api/loans', ['barcode' => 'LATE'])->assertCreated()->json();
        $this->travel(34)->days();
        $this->artisan('library:assess-fines')->assertSuccessful();
        $this->assertDatabaseHas('fines', ['loan_id' => $loan['id'], 'assessed_fils' => 5000]);
        $this->postJson('/api/loans', ['barcode' => 'ANOTHER'])->assertCreated();
        $this->travel(2)->hours();
        $this->postJson('/api/loans', ['barcode' => 'THIRD'])->assertUnprocessable()->assertJsonValidationErrors('fines');

        $desk = $this->member('librarian');
        $this->actingAs($desk)->postJson('/api/loans/'.$loan['id'].'/return')->assertOk();
        $fine = DB::table('fines')->where('loan_id', $loan['id'])->first();
        $this->assertSame(5250, $fine->assessed_fils);
        $this->postJson("/api/admin/fines/$fine->id/pay", ['amount_fils' => 100, 'reason' => 'Desk receipt'])->assertOk();
        $this->postJson("/api/admin/fines/$fine->id/waive", ['amount_fils' => 150, 'reason' => 'Approved appeal'])->assertOk()->assertJsonPath('settled_fils', 250);
        $this->assertDatabaseHas('fine_transactions', ['fine_id' => $fine->id, 'actor_id' => $desk->id, 'action' => 'waive', 'reason' => 'Approved appeal']);
        $this->actingAs($student)->postJson('/api/loans', ['barcode' => 'THIRD'])->assertCreated();
        $this->actingAs($this->member('admin'))->get('/admin/audit')->assertOk()->assertSee('fine.waive');
    }

    public function test_renewing_an_overdue_loan_keeps_the_accrued_fine(): void
    {
        $this->copy('RENEW-LATE');
        $student = $this->member();
        $loan = $this->actingAs($student)->postJson('/api/loans', ['barcode' => 'RENEW-LATE'])->assertCreated()->json();
        $this->travel(15)->days();
        $this->postJson('/api/loans/'.$loan['id'].'/renew')->assertOk()->assertJsonPath('prior_fine_fils', 250);
        $this->getJson('/api/loans/mine')->assertOk()->assertJsonPath('data.0.balance_fils', 250);
        $this->postJson('/api/loans/'.$loan['id'].'/renew')->assertOk()->assertJsonPath('prior_fine_fils', 250);
        $this->assertDatabaseHas('fines', ['loan_id' => $loan['id'], 'assessed_fils' => 250]);
    }

    public function test_librarian_cannot_withdraw_a_copy_in_circulation(): void
    {
        $title = $this->copy('ACTIVE-1');
        $id = DB::table('copies')->where('barcode', 'ACTIVE-1')->value('id');
        $this->actingAs($this->member())->postJson('/api/loans', ['barcode' => 'ACTIVE-1'])->assertCreated();
        $this->actingAs($this->member('librarian'))->get("/admin/titles/$title")->assertOk()->assertSee('ACTIVE-1');
        $this->postJson("/api/admin/titles/$title/copies", ['copy_id' => $id, 'barcode' => 'ACTIVE-1', 'withdraw' => true])
            ->assertConflict();
        $this->assertDatabaseHas('copies', ['id' => $id, 'withdrawn_at' => null]);
    }

    public function test_csv_import_reports_bad_rows_and_demand_counts_the_current_week(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(12, 0));
        $desk = $this->member('librarian');
        $csv = UploadedFile::fake()->createWithContent('catalog.csv', "title,author,subject,isbn,type,barcode\nMaps,Author,Testing,12345,book,MAP-1\nMaps,Author,Testing,12345,missing,MAP-2\n");
        $this->actingAs($desk)->postJson('/api/admin/catalog/import', ['catalog' => $csv])->assertOk()
            ->assertJsonPath('imported', 1)->assertJsonCount(1, 'errors');
        $title = DB::table('titles')->where('title', 'Maps')->value('id');
        $this->actingAs($this->member())->postJson('/api/loans', ['barcode' => 'MAP-1'])->assertCreated();
        $this->actingAs($this->member())->postJson('/api/holds', ['title_id' => $title])->assertCreated();
        $this->actingAs($desk)->getJson('/api/admin/demand')->assertOk()
            ->assertJsonPath('titles.data.0.loans', 1)->assertJsonPath('titles.data.0.holds', 1)->assertJsonPath('titles.data.0.queue', 1);
        $this->get('/desk')->assertOk();
    }

    public function test_an_available_book_can_be_reserved_and_released(): void
    {
        $title = $this->copy('BOOK-RESERVE');
        $owner = $this->member();
        $this->actingAs($owner)->get("/catalog/$title")->assertSee('Place hold');
        $hold = $this->postJson('/api/holds', ['title_id' => $title])->assertCreated()
            ->assertJsonPath('status', 'ready')->json('id');

        $this->actingAs($this->member())->getJson('/api/catalog')->assertJsonPath('data.0.available_count', 0);
        $this->postJson('/api/loans', ['barcode' => 'BOOK-RESERVE'])->assertConflict();
        $this->actingAs($owner)->postJson("/api/holds/$hold/cancel")->assertOk();
        $this->getJson('/api/catalog')->assertJsonPath('data.0.available_count', 1);
    }

    public function test_a_current_equipment_reservation_changes_copy_availability_until_cancelled(): void
    {
        $title = $this->copy('EQUIP-RESERVE', 'equipment', 'Camera');
        $owner = $this->member('staff');
        $today = now(config('library.timezone'))->toDateString();
        $reservation = $this->actingAs($owner)->postJson('/api/equipment/reservations', [
            'title_id' => $title, 'starts_on' => $today, 'ends_on' => $today,
        ])->assertCreated()->json('id');

        $this->get('/reading')->assertSee('EQUIP-RESERVE')->assertSee('Cancel reservation');
        $this->actingAs($this->member('staff'))->get("/catalog/$title")->assertSee('0 of 1 copies available');
        $this->postJson('/api/loans', ['barcode' => 'EQUIP-RESERVE'])->assertConflict();
        $this->postJson("/api/equipment/reservations/$reservation/cancel")->assertNotFound();

        $this->actingAs($owner)->postJson("/api/equipment/reservations/$reservation/cancel")->assertOk();
        $this->getJson('/api/catalog?available=1')->assertJsonPath('data.0.available_count', 1);
    }

    public function test_equipment_booking_uses_the_next_copy_when_the_first_is_reserved(): void
    {
        $title = $this->copy('CAMERA-A', 'equipment', 'Camera');
        DB::table('copies')->insert(['title_id' => $title, 'barcode' => 'CAMERA-B']);
        $today = now(config('library.timezone'))->toDateString();
        $dates = ['title_id' => $title, 'starts_on' => $today, 'ends_on' => $today];

        $this->actingAs($this->member('staff'))->postJson('/api/equipment/reservations', $dates)->assertCreated();
        $this->actingAs($this->member('staff'))->postJson('/api/equipment/reservations', $dates)->assertCreated();
        $this->get('/reading')->assertSee('CAMERA-B')->assertDontSee('CAMERA-A');
        $this->postJson('/api/equipment/reservations', $dates)->assertConflict();
    }

    public function test_equipment_reservations_reject_overlap_and_reading_links_can_be_revoked(): void
    {
        $id = $this->copy('LAPTOP', 'equipment', 'Laptop');
        $start = now(config('library.timezone'))->addDays(10)->toDateString();
        $end = now(config('library.timezone'))->addDays(11)->toDateString();
        $request = ['title_id' => $id, 'starts_on' => $start, 'ends_on' => $end];
        $this->actingAs($this->member())->postJson('/api/equipment/reservations', $request)->assertForbidden();
        $this->actingAs($this->member('staff'))->postJson('/api/equipment/reservations', $request)->assertCreated();
        $this->postJson('/api/equipment/reservations', $request)->assertConflict();
        $this->postJson('/api/reading', ['title_id' => $id, 'action' => 'add'])->assertOk();
        $url = $this->postJson('/api/reading', ['action' => 'share'])->assertOk()->json('share_url');
        $this->get($url)->assertOk()->assertSee('Laptop');
        $this->get('/reading')->assertOk()->assertSee('Equipment reservations');
        $this->postJson('/api/reading', ['action' => 'revoke'])->assertOk();
        $this->get($url)->assertNotFound();
    }

    public function test_reminders_deduplicate_and_old_history_is_anonymized(): void
    {
        $this->copy('REMINDER');
        $student = $this->member();
        $loan = $this->actingAs($student)->postJson('/api/loans', ['barcode' => 'REMINDER'])->assertCreated()->json();
        $this->travel(12)->days();
        $this->artisan('library:send-notices')->assertSuccessful();
        $this->artisan('library:send-notices')->assertSuccessful();
        $this->assertDatabaseCount('library_notices', 1);
        $this->assertDatabaseMissing('library_notices', ['sent_at' => null]);
        $this->actingAs($this->member('librarian'))->postJson('/api/loans/'.$loan['id'].'/return')->assertOk();
        $this->travel(13)->months();
        $this->artisan('library:prune')->assertSuccessful();
        $this->assertDatabaseHas('loans', ['id' => $loan['id'], 'user_id' => null]);
        $this->actingAs($student)->getJson('/api/loans/mine')->assertOk()->assertJsonPath('total', 0);
    }

    private function member(string $role = 'student'): User
    {
        return User::factory()->create(['role' => $role, 'password' => null]);
    }

    private function copy(string $barcode, string $type = 'book', string $title = 'Catalog title'): int
    {
        $id = DB::table('titles')->insertGetId(['title' => $title, 'author' => 'Example Author', 'subject' => 'Testing', 'type' => $type]);
        DB::table('copies')->insert(['title_id' => $id, 'barcode' => $barcode]);

        return $id;
    }
}
