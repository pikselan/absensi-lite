<?php
declare(strict_types=1);
/** Validasi backend umum sebelum operasi tulis; panjang byte konservatif. */
function validate_form_input(string $returnPage): void
{
    $limits = ['member_code'=>50,'full_name'=>150,'email'=>150,'phone'=>30,'department'=>100,
        'position'=>100,'notes'=>10000,'label'=>100,'uid'=>64,'name'=>100,'username'=>50,
        'password'=>72,'system_name'=>150];
    foreach ($limits as $key=>$max) {
        if (isset($_POST[$key]) && (!is_string($_POST[$key]) || strlen($_POST[$key])>$max)) {
            flash('error', 'Data ' . $key . ' tidak valid atau terlalu panjang.'); redirect($returnPage);
        }
    }
    if (post_param('email') !== '' && !filter_var(post_param('email'), FILTER_VALIDATE_EMAIL)) {
        flash('error','Format email tidak valid.'); redirect($returnPage);
    }
    foreach (['id','member_id','role_id'] as $key) {
        if ($key === 'member_id' && ($_POST[$key] ?? null) === '') { continue; }
        if (isset($_POST[$key]) && (!is_string($_POST[$key]) || !ctype_digit($_POST[$key]) || (int) $_POST[$key]<1)) {
            flash('error','Identitas data tidak valid.'); redirect($returnPage);
        }
    }
}

function validate_date_filters(string $from, string $to): void
{
    foreach ([$from,$to] as $value) {
        if ($value === '') { continue; }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) { http_response_code(422); exit('Tanggal tidak valid.'); }
    }
    if ($from !== '' && $to !== '' && $from > $to) { http_response_code(422); exit('Rentang tanggal tidak valid.'); }
}

function csv_safe($value): string
{
    $value = (string) $value;
    return preg_match('/^[\s]*[=+@\-\t\r\n]/u', $value) ? "'" . $value : $value;
}
