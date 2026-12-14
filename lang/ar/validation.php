<?php

return [
    'after_or_equal' => 'يجب أن يكون :attribute في تاريخ :date أو بعده.',
    'alpha_dash' => 'يجب أن يحتوي :attribute على أحرف أو أرقام أو شرطات فقط.',
    'boolean' => 'يجب أن يكون :attribute قيمة منطقية.',
    'date_format' => 'يجب أن يطابق :attribute الصيغة :format.',
    'exists' => 'القيمة المختارة لحقل :attribute غير موجودة.',
    'file' => 'يجب أن يكون :attribute ملفًا.',
    'in' => 'القيمة المختارة لحقل :attribute غير صالحة.',
    'integer' => 'يجب أن يكون :attribute عددًا صحيحًا.',
    'max' => [
        'file' => 'يجب ألا يتجاوز حجم :attribute ‏:max كيلوبايت.',
        'numeric' => 'يجب ألا يتجاوز :attribute ‏:max.',
        'string' => 'يجب ألا يتجاوز :attribute ‏:max حرفًا.',
    ],
    'min' => ['numeric' => 'يجب ألا يقل :attribute عن :min.'],
    'required' => 'يرجى إدخال :attribute.',
    'required_if' => 'يرجى إدخال :attribute عند اختيار :value في :other.',
    'string' => 'يجب أن يكون :attribute نصًا.',
    'unique' => 'قيمة :attribute مستخدمة بالفعل.',
    'attributes' => [
        'action' => 'الإجراء', 'amount_fils' => 'المبلغ', 'author' => 'المؤلف', 'available' => 'التوفّر',
        'barcode' => 'الباركود', 'catalog' => 'ملف الفهرس', 'code' => 'رمز الدخول', 'copy_id' => 'النسخة',
        'days' => 'مدة الإعارة', 'ends_on' => 'تاريخ النهاية', 'fine_fils' => 'الغرامة اليومية',
        'id' => 'المعرّف', 'isbn' => 'الرقم الدولي للكتاب', 'max_open' => 'الحد الأقصى للإعارات',
        'member_id' => 'العضو', 'password' => 'كلمة المرور', 'q' => 'عبارة البحث', 'reason' => 'السبب',
        'renewals' => 'عدد التجديدات', 'role' => 'الدور', 'starts_on' => 'تاريخ البداية',
        'state' => 'حالة الدخول', 'subject' => 'الموضوع', 'title' => 'العنوان', 'title_id' => 'العنوان',
        'type' => 'النوع', 'username' => 'اسم المستخدم', 'week' => 'تاريخ الأسبوع', 'withdraw' => 'السحب',
    ],
];
