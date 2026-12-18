<?php
/**
 * Inside The Book webinar — live config.
 */
return [
    'slug' => 'inside-the-book',
    'title' => 'Inside The Book',
    'title_fa' => 'وبینار Inside The Book',
    'subtitle' => 'ثبت‌نام معلمان زبان — دسترسی به اتاق آنلاین',
    // Display: strikethrough list price, charge sale price
    'list_price_toman' => 700000,
    'amount_toman' => 649000,
    // Promo codes (case-insensitive). percent is off list_price_toman.
    'discount_codes' => [
        'LearnMax20' => [
            'percent' => 20,
            'capacity' => 70,
        ],
    ],
    'alocom_event_id' => 1715480,
    'alocom_service_id' => 321906,
    'alocom_service_type' => 'webinar',
    'alocom_slug' => 'inside-the-book',
    'alocom_link' => 'https://event.alocom.co/class/learnmaxacademy/inside-the-book',
    'share_url' => 'https://edu.learnmaxacademy.ir/webinar/inside-the-book/',
    'callback_url' => 'https://edu.learnmaxacademy.ir/webinar/inside-the-book/callback.php',
    'brand' => 'LearnMax Academy',
];
