<?php

namespace Database\Seeders;

use App\Models\User;
use App\Services\Circulation;
use App\Services\EquipmentReservations;
use App\Services\LibraryAudit;
use App\Services\LibraryFines;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use stdClass;

class LibraryShowcaseSeeder extends Seeder
{
    public function run(Circulation $circulation, EquipmentReservations $reservations, LibraryFines $fines, LibraryAudit $audit): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new RuntimeException('Sample activity is available only for local and testing environments.');
        }

        $password = getenv('LIBRARY_SHOWCASE_PASSWORD');
        if (! is_string($password) || strlen($password) < 12 || strlen($password) > 72) {
            throw new RuntimeException('Set LIBRARY_SHOWCASE_PASSWORD to a password of 12–72 bytes.');
        }

        DB::transaction(function () use ($password, $circulation, $reservations, $fines, $audit): void {
            $accounts = [
                'student' => 'Sample Student · طالب',
                'staff' => 'Sample Staff · موظف',
                'librarian' => 'Sample Librarian · أمين المكتبة',
                'admin' => 'Sample Admin · مدير النظام',
            ];
            $emails = array_map(fn (string $role): string => "$role@libraloan.example.test", array_keys($accounts));
            if (User::query()->whereIn('email', $emails)->exists()) {
                $this->command?->warn('Sample account emails already exist. Skipping sample data.');

                return;
            }

            $users = [];
            foreach ($accounts as $role => $name) {
                $user = new User(['name' => $name, 'email' => "$role@libraloan.example.test", 'password' => $password]);
                $user->role = $role;
                $user->save();
                $users[$role] = $user->id;
            }
            $student = $users['student'];
            $staff = $users['staff'];
            $librarian = $users['librarian'];
            $admin = $users['admin'];

            $design = $this->item('SC-101', 'Designing Campus Spaces', 'Design', 'book');
            $writing = $this->item('SC-102', 'دليل الكتابة البحثية', 'الكتابة الأكاديمية', 'book');
            $maps = $this->item('SC-103', 'Field Guide to Campus Maps', 'Geography', 'book');
            $energy = $this->item('SC-104', 'الطاقة المتجددة في الأردن', 'الهندسة', 'book');
            $camera = $this->item('SC-201', 'Campus Interview Camera', 'Photography', 'equipment');
            $recorder = $this->item('SC-202', 'Portable Field Recorder', 'Audio', 'equipment');

            foreach ($users as $role => $id) {
                $audit->record($admin, 'account.created', 'user', $id, ['role' => $role, 'sample' => true]);
            }

            $studentLoan = $circulation->borrow($librarian, $student, $design->barcode);
            $circulation->renew($student, $studentLoan->id);
            $circulation->borrow($librarian, $staff, $writing->barcode);
            $circulation->placeHold($student, $writing->title_id);

            $shortLoan = $circulation->borrow($librarian, $staff, $maps->barcode);
            $circulation->placeHold($student, $maps->title_id);
            $circulation->returnCopy($librarian, $shortLoan->id);
            $circulation->borrow($librarian, $staff, $recorder->barcode);

            $lateLoan = $circulation->borrow($librarian, $student, $energy->barcode);
            DB::table('loans')->where('id', $lateLoan->id)->update([
                'borrowed_at' => now()->subDays($lateLoan->days + 4),
                'due_at' => now()->subDays(4),
            ]);
            $circulation->returnCopy($librarian, $lateLoan->id);
            $fine = DB::table('fines')->where('loan_id', $lateLoan->id)->first();
            if ($fine && $fine->assessed_fils >= 4) {
                $amount = intdiv($fine->assessed_fils, 4);
                $fines->settle($librarian, $fine->id, 'pay', $amount, 'Sample partial desk payment');
                $fines->settle($librarian, $fine->id, 'waive', $amount, 'Sample partial waiver');
            }

            $start = now(config('library.timezone'))->addDays(2);
            $reservations->book($staff, $camera->title_id, $start->toDateString(), $start->copy()->addDay()->toDateString());

            foreach ([$student => [$design, $energy], $staff => [$writing, $camera]] as $memberId => $items) {
                $list = DB::table('reading_lists')->insertGetId([
                    'user_id' => $memberId, 'share_token' => $memberId === $student ? Str::random(64) : null,
                ]);
                DB::table('reading_list_titles')->insert(array_map(
                    fn (stdClass $item): array => ['reading_list_id' => $list, 'title_id' => $item->title_id],
                    $items,
                ));
            }
        }, 5);
    }

    private function item(string $barcode, string $title, string $subject, string $type): stdClass
    {
        $titleId = DB::table('titles')->insertGetId([
            'title' => $title,
            'author' => $type === 'book' ? 'LibraLoan Sample Collection' : 'Campus Media Lab',
            'subject' => $subject,
            'type' => $type,
        ]);
        DB::table('copies')->insert(['title_id' => $titleId, 'barcode' => $barcode]);

        return (object) ['title_id' => $titleId, 'barcode' => $barcode];
    }
}
