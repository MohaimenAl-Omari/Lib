<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class LibraryDemoSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['The Atlas of Quiet Cities', 'Leila Haroun', 'Architecture', '9780000000002', 'book', 2],
            ['Algorithms in the Wild', 'Samir Haddad', 'Computer Science', '9780000000019', 'book', 1],
            ['Field Notes on Desert Ecology', 'Maya Nasser', 'Environmental Science', '9780000000026', 'book', 2],
            ['History of the Printed Page', 'Rana Saleh', 'History', '9780000000033', 'book', 1],
            ['Materials and Their Stories', 'Omar Khalil', 'Engineering', '9780000000040', 'book', 1],
            ['Designing for Public Life', 'Nour Mansour', 'Design', '9780000000057', 'book', 2],
            ['ThinkPad Field Laptop', 'Campus Media Lab', 'Computing', null, 'equipment', 1],
            ['Mirrorless Field Camera', 'Campus Media Lab', 'Photography', null, 'equipment', 1],
            ['Arabic Typography in Context', 'Huda Mansour', 'Design', null, 'book', 3],
            ['Database Systems by Example', 'Tariq Saleh', 'Computer Science', null, 'book', 4],
            ['The Physics of Everyday Motion', 'Nada Qasem', 'Physics', null, 'book', 2],
            ['Principles of Clinical Nutrition', 'Salma Odeh', 'Health Sciences', null, 'book', 3],
            ['The Geography of Water', 'Amal Rahman', 'Environmental Science', null, 'book', 2],
            ['Writing for Research', 'Sana Nasser', 'Academic Writing', null, 'book', 4],
            ['Linear Algebra for Engineers', 'Faris Karim', 'Mathematics', null, 'book', 3],
            ['Understanding Urban Transport', 'Hassan Zaid', 'Engineering', null, 'book', 2],
            ['Introduction to Embedded Systems', 'Mariam Khatib', 'Engineering', null, 'book', 3],
            ['Networks and Distributed Systems', 'Zaid Darwish', 'Computer Science', null, 'book', 3],
            ['Cell Biology in the Laboratory', 'Hana Ibrahim', 'Life Sciences', null, 'book', 2],
            ['The Economics of Public Services', 'Omar Jaber', 'Economics', null, 'book', 2],
            ['Photography for Field Research', 'Nadia Faris', 'Photography', null, 'book', 2],
            ['Reading the Built Environment', 'Layla Barakat', 'Architecture', null, 'book', 3],
            ['Environmental Chemistry Essentials', 'Jana Saad', 'Chemistry', null, 'book', 2],
            ['Jordanian Heritage and Architecture', 'Yousef Hamdan', 'History', null, 'book', 3],
            ['Probability and Data Literacy', 'Rami Khalil', 'Mathematics', null, 'book', 4],
            ['Renewable Energy Systems', 'Dina Samara', 'Engineering', null, 'book', 3],
            ['مدخل إلى هندسة البرمجيات', 'نور الحسن', 'علوم الحاسوب', null, 'book', 3],
            ['أساسيات الإحصاء التطبيقي', 'رامي خليل', 'الرياضيات', null, 'book', 2],
            ['العمارة في المدن الأردنية', 'هبة منصور', 'العمارة', null, 'book', 2],
            ['دليل الكتابة الأكاديمية', 'سناء ناصر', 'الكتابة الأكاديمية', null, 'book', 3],
            ['البيئة والتنوع الحيوي', 'ليلى عودة', 'علوم البيئة', null, 'book', 2],
            ['مبادئ التصوير الرقمي', 'نادية فارس', 'التصوير', null, 'book', 2],
            ['Portable Audio Recorder', 'Campus Media Lab', 'Audio', null, 'equipment', 3],
            ['Conference Microphone Kit', 'Campus Media Lab', 'Audio', null, 'equipment', 2],
            ['USB Document Camera', 'Campus Media Lab', 'Teaching', null, 'equipment', 2],
            ['Compact Tripod Kit', 'Campus Media Lab', 'Photography', null, 'equipment', 3],
            ['Portable Presentation Projector', 'Campus Media Lab', 'Teaching', null, 'equipment', 2],
            ['Field Tablet Kit', 'Campus Media Lab', 'Computing', null, 'equipment', 3],
        ] as $index => [$title, $author, $subject, $isbn, $type, $count]) {
            $fields = compact('title', 'author', 'subject', 'isbn', 'type');
            $id = DB::table('copies')->where('barcode', sprintf('LL-%03d-01', $index + 1))->value('title_id')
                ?? ($isbn ? DB::table('titles')->where('isbn', $isbn)->value('id') : DB::table('titles')->where($fields)->value('id'))
                ?? DB::table('titles')->insertGetId($fields);
            for ($copy = 1; $copy <= $count; $copy++) {
                DB::table('copies')->insertOrIgnore(['title_id' => $id, 'barcode' => sprintf('LL-%03d-%02d', $index + 1, $copy)]);
            }
        }

        if (getenv('LIBRARY_LOAD_FIXTURES') === '1') {
            for ($item = 1; $item <= 300; $item++) {
                $title = "Load Test Title $item";
                $id = DB::table('titles')->where('title', $title)->value('id') ?? DB::table('titles')->insertGetId([
                    'title' => $title, 'author' => 'Synthetic Author', 'subject' => 'Load testing', 'type' => 'book',
                ]);
                DB::table('copies')->insertOrIgnore(array_map(fn (int $copy): array => ['title_id' => $id, 'barcode' => "LOAD-$item-$copy"], range(1, 10)));
            }
        }
    }
}
