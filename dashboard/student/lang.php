<?php
/**
 * Student Panel Multi-Language Support (Persian / English)
 * Learn Max
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// 1. Language switching via GET parameter
if (isset($_GET['lang']) && in_array($_GET['lang'], ['fa', 'en'], true)) {
    $selected_lang = $_GET['lang'];
    $_SESSION['student_lang'] = $selected_lang;
    setcookie('student_lang', $selected_lang, time() + (365 * 86400), '/');

    // Clean redirect without ?lang= parameter
    $query = $_GET;
    unset($query['lang']);
    $target = strtok($_SERVER['REQUEST_URI'], '?');
    if (!empty($query)) {
        $target .= '?' . http_build_query($query);
    }
    header("Location: " . $target);
    exit;
}

// 2. Active language detection (Session > Cookie > Default: fa)
$student_lang = $_SESSION['student_lang'] ?? $_COOKIE['student_lang'] ?? 'fa';
if (!in_array($student_lang, ['fa', 'en'], true)) {
    $student_lang = 'fa';
}

// 3. Helper functions
function st_lang(): string {
    global $student_lang;
    return $student_lang ?? 'fa';
}

function st_is_en(): bool {
    return st_lang() === 'en';
}

function st_is_rtl(): bool {
    return st_lang() === 'fa';
}

function st_dir(): string {
    return st_is_rtl() ? 'rtl' : 'ltr';
}

function st_lang_url(string $lang): string {
    $params = $_GET;
    $params['lang'] = $lang;
    $url = strtok($_SERVER['REQUEST_URI'], '?');
    return htmlspecialchars($url . '?' . http_build_query($params));
}

// 4. Translation Dictionary
$GLOBALS['st_translations'] = [
    // General & System
    'panel_title_suffix' => ['fa' => 'پنل آموزشی', 'en' => 'Student Portal'],
    'role_student'       => ['fa' => 'دانش‌آموز', 'en' => 'Student'],
    'logout'             => ['fa' => 'خروج', 'en' => 'Log Out'],
    'select_language'    => ['fa' => 'انتخاب زبان', 'en' => 'Select Language'],
    'fa_lang'            => ['fa' => 'فارسی', 'en' => 'Persian'],
    'en_lang'            => ['fa' => 'انگلیسی', 'en' => 'English'],

    // Navigation Items
    'nav_dashboard'      => ['fa' => 'داشبورد', 'en' => 'Dashboard'],
    'nav_classes'        => ['fa' => 'کلاس‌های من', 'en' => 'My Classes'],
    'nav_attendance'     => ['fa' => 'حضور و غیاب', 'en' => 'Attendance'],
    'nav_homework'       => ['fa' => 'وضعیت تکالیف', 'en' => 'Homework Status'],
    'nav_assignments'    => ['fa' => 'تکالیف', 'en' => 'Assignments'],
    'nav_quizzes'        => ['fa' => 'آزمون‌ها', 'en' => 'Quizzes'],
    'nav_psych_tests'    => ['fa' => 'آزمون روانشناسی', 'en' => 'Psychological Tests'],
    'nav_report_card'    => ['fa' => 'کارنامه', 'en' => 'Report Card'],
    'nav_bookstore'      => ['fa' => 'سفارش کتاب', 'en' => 'Bookstore'],
    'nav_announcements'  => ['fa' => 'اطلاعیه‌ها', 'en' => 'Announcements'],
    'nav_profile'        => ['fa' => 'پروفایل', 'en' => 'Profile'],

    // Page Titles
    'page_index'         => ['fa' => 'داشبورد دانش‌آموز', 'en' => 'Student Dashboard'],
    'page_classes'       => ['fa' => 'کلاس‌های من', 'en' => 'My Classes'],
    'page_attendance'    => ['fa' => 'حضور و غیاب', 'en' => 'Attendance'],
    'page_homework'      => ['fa' => 'وضعیت تکالیف', 'en' => 'Homework Status'],
    'page_assignments'   => ['fa' => 'تکالیف', 'en' => 'Assignments'],
    'page_quizzes'       => ['fa' => 'آزمون‌ها', 'en' => 'Quizzes'],
    'page_psych_tests'   => ['fa' => 'آزمون روانشناسی', 'en' => 'Psychological Tests'],
    'page_report_card'   => ['fa' => 'کارنامه عملکرد', 'en' => 'Term Performance Report'],
    'page_bookstore'     => ['fa' => 'سفارش کتاب', 'en' => 'Book Store'],
    'page_profile'       => ['fa' => 'پروفایل من', 'en' => 'My Profile'],
    'page_announcements' => ['fa' => 'اطلاعیه‌ها', 'en' => 'Announcements'],

    // Dashboard Cards (index.php)
    'card_bookstore'     => ['fa' => 'سفارش کتاب', 'en' => 'Book Store'],
    'card_bookstore_sub' => ['fa' => 'کتاب‌های درسی و منابع', 'en' => 'Textbooks & Materials'],
    'card_classes'       => ['fa' => 'کلاس‌های من', 'en' => 'My Classes'],
    'card_classes_active'=> ['fa' => 'کلاس فعال', 'en' => 'Active Classes'],
    'card_attendance'    => ['fa' => 'حضور و غیاب', 'en' => 'Attendance'],
    'card_attendance_sub'=> ['fa' => 'سوابق جلسات و تاخیر', 'en' => 'Roll Call & Records'],
    'card_homework'      => ['fa' => 'وضعیت تکالیف', 'en' => 'Homework Status'],
    'card_homework_sub'  => ['fa' => 'پیگیری و ارزیابی تکالیف', 'en' => 'Submission Tracking'],
    'card_assignments'   => ['fa' => 'تکالیف', 'en' => 'Assignments'],
    'card_assignments_sub'=> ['fa' => 'مشاهده و آپلود', 'en' => 'View & Upload'],
    'card_quizzes'       => ['fa' => 'آزمون‌ها', 'en' => 'Quizzes'],
    'card_quizzes_sub'   => ['fa' => 'کوییز و آزمون‌های کلاسی', 'en' => 'Class Quizzes & Tests'],
    'card_psych'         => ['fa' => 'آزمون روانشناسی', 'en' => 'Psychological Tests'],
    'card_psych_sub'     => ['fa' => 'NEO-60 و Big Five', 'en' => 'NEO-60 & Big Five'],
    'card_report_card'   => ['fa' => 'کارنامه', 'en' => 'Report Card'],
    'card_report_card_sub'=> ['fa' => 'عملکرد و نمرات ترمی', 'en' => 'Term Scores & Progress'],
    'card_announcements' => ['fa' => 'اطلاعیه‌ها', 'en' => 'Announcements'],
    'card_announcements_sub'=> ['fa' => 'پیام‌ها و اخبار آموزشی', 'en' => 'News & Notices'],
    'card_profile'       => ['fa' => 'پروفایل', 'en' => 'Profile'],
    'card_profile_sub'   => ['fa' => 'مشخصات و تغییر رمز', 'en' => 'Settings & Information'],

    // Classes & Sessions
    'term'               => ['fa' => 'ترم', 'en' => 'Term'],
    'teacher'            => ['fa' => 'معلم', 'en' => 'Instructor'],
    'schedule'           => ['fa' => 'زمان', 'en' => 'Schedule'],
    'day'                => ['fa' => 'روز', 'en' => 'Days'],
    'odd_days'           => ['fa' => '(یکشنبه/سه‌شنبه/پنجشنبه) روز فرد ', 'en' => 'Odd Days (Sun / Tue / Thu)'],
    'even_days'          => ['fa' => 'روز زوج (شنبه/دوشنبه/چهارشنبه) ', 'en' => 'Even Days (Sat / Mon / Wed)'],
    'no_classes_found'   => ['fa' => 'کلاسی برای شما ثبت نشده است', 'en' => 'No classes registered for you'],
    'online_class'       => ['fa' => 'کلاس آنلاین', 'en' => 'Online Class'],
    'private_class'      => ['fa' => 'کلاس خصوصی', 'en' => 'Private Class'],
    'in_person_class'    => ['fa' => 'کلاس حضوری', 'en' => 'In-Person Class'],
    'join_online'        => ['fa' => 'ورود به کلاس آنلاین', 'en' => 'Join Online Class'],
    'join_alocom_room'   => ['fa' => 'ورود به اتاق الوکام', 'en' => 'Join Alocom Room'],
    'join_online_event'  => ['fa' => 'ورود به رویداد آنلاین', 'en' => 'Join Online Event'],
    'session'            => ['fa' => 'جلسه', 'en' => 'Session'],
    'status_present'     => ['fa' => 'حاضر', 'en' => 'Present'],
    'status_absent'      => ['fa' => 'غایب', 'en' => 'Absent'],
    'status_late'        => ['fa' => 'تأخیر', 'en' => 'Late'],
    'status_not_held'    => ['fa' => 'برگزار نشده', 'en' => 'Not Held'],
    'not_set'            => ['fa' => 'تعیین نشده', 'en' => 'Not Specified'],
    'unknown'            => ['fa' => 'نامشخص', 'en' => 'Unknown'],

    // Alocom Credentials
    'alocom_kicker'      => ['fa' => 'نام کاربری و رمز الوکام', 'en' => 'Alocom Class Credentials'],
    'username'           => ['fa' => 'نام کاربری', 'en' => 'Username'],
    'password'           => ['fa' => 'رمز عبور', 'en' => 'Password'],
    'copy_username'      => ['fa' => 'کپی نام کاربری', 'en' => 'Copy Username'],
    'copy_password'      => ['fa' => 'کپی رمز', 'en' => 'Copy Password'],
    'copied'             => ['fa' => 'کپی شد', 'en' => 'Copied!'],

    // Homework & Attendance Page Keys
    'homework_item'      => ['fa' => 'تکلیف', 'en' => 'Homework'],
    'hw_done'            => ['fa' => 'انجام شده', 'en' => 'Complete'],
    'hw_incomplete'      => ['fa' => 'ناتمام', 'en' => 'Incomplete'],
    'hw_not_submitted'   => ['fa' => 'ارسال نشده', 'en' => 'Not Submitted'],
    'hw_none'            => ['fa' => 'بدون تکلیف', 'en' => 'No Homework'],
];

function st_t(string $key, ?string $fallback = null): string {
    global $st_translations;
    $lang = st_lang();
    if (isset($st_translations[$key][$lang])) {
        return $st_translations[$key][$lang];
    }
    return $fallback ?? $key;
}
