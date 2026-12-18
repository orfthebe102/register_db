<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');

function respond(int $statusCode, string $title, string $message): void
{
    http_response_code($statusCode);
    $safeTitle = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

    echo <<<HTML
<!DOCTYPE html>
<html lang="th">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>{$safeTitle}</title>
  <style>
    body { margin: 0; padding: 48px 20px; background: #f4f7fb; color: #17243b; font-family: "Segoe UI", Tahoma, sans-serif; }
    main { max-width: 600px; margin: 0 auto; padding: 32px; border: 1px solid #e3eaf3; border-radius: 16px; background: #fff; box-shadow: 0 16px 42px rgb(27 55 95 / 8%); }
    h1 { margin-top: 0; color: #183b72; }
    p { line-height: 1.7; }
    a { color: #245db2; }
  </style>
</head>
<body>
  <main>
    <h1>{$safeTitle}</h1>
    <p>{$safeMessage}</p>
    <a href="register.html">กลับไปหน้าแบบฟอร์ม</a>
  </main>
</body>
</html>
HTML;
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, 'ไม่สามารถส่งคำขอได้', 'กรุณาส่งข้อมูลผ่านแบบฟอร์มสมัครสมาชิก');
}

$fields = [
    'national_id' => ['column' => 'national_id', 'maxLength' => 13, 'type' => 'national_id'],
    'Name_th' => ['column' => 'Name th', 'maxLength' => 100, 'type' => 'text'],
    'Name_en' => ['column' => 'Name en', 'maxLength' => 100, 'type' => 'text'],
    'faculy' => ['column' => 'faculy', 'maxLength' => 255, 'type' => 'text'],
    'center' => ['column' => 'center', 'maxLength' => 150, 'type' => 'text'],
    'major' => ['column' => 'major', 'maxLength' => 100, 'type' => 'text'],
    'minor' => ['column' => 'minor', 'maxLength' => 100, 'type' => 'text'],
    'degree_level' => ['column' => 'degree_level', 'maxLength' => 10, 'type' => 'text'],
    'degree_name' => ['column' => 'degree_name', 'maxLength' => 100, 'type' => 'text'],
    'admit_year' => ['column' => 'admit_year', 'maxLength' => 10, 'type' => 'integer'],
    'student_status' => ['column' => 'student_status', 'maxLength' => 100, 'type' => 'text'],
    'admission_type' => ['column' => 'admission_type', 'maxLength' => 100, 'type' => 'text'],
    'graduation_date' => ['column' => 'graduation_date', 'maxLength' => 10, 'type' => 'integer'],
    'prev_education_level' => ['column' => 'prev_education_level', 'maxLength' => 100, 'type' => 'text'],
    'prev_school_name' => ['column' => 'prev_school_name', 'maxLength' => 100, 'type' => 'text'],
    'advisor_id' => ['column' => 'advisor_id', 'maxLength' => 100, 'type' => 'text'],
];

$values = [];
$errors = [];

foreach ($fields as $inputName => $field) {
    $rawValue = $_POST[$inputName] ?? '';

    if (!is_string($rawValue)) {
        $errors[] = "ข้อมูล{$inputName}ไม่ถูกต้อง";
        continue;
    }

    $value = trim($rawValue);
    if ($value === '') {
        $values[$field['column']] = null;
        continue;
    }

    if ($field['type'] === 'national_id') {
        if (!preg_match('/\A[0-9]{13}\z/', $value)) {
            $errors[] = 'เลขประจำตัวประชาชนต้องเป็นตัวเลข 13 หลัก';
            continue;
        }
        $values[$field['column']] = $value;
        continue;
    }

    if ($field['type'] === 'integer') {
        if (!preg_match('/\A[0-9]{1,10}\z/', $value)) {
            $errors[] = "ข้อมูล{$inputName}ต้องเป็นจำนวนเต็มไม่ติดลบ";
            continue;
        }

        $normalizedValue = ltrim($value, '0');
        $normalizedValue = $normalizedValue === '' ? '0' : $normalizedValue;
        if (strlen($normalizedValue) > 10
            || (strlen($normalizedValue) === 10 && strcmp($normalizedValue, '2147483647') > 0)) {
            $errors[] = "ข้อมูล{$inputName}เกินขอบเขตจำนวนเต็มของฐานข้อมูล";
            continue;
        }

        $values[$field['column']] = (int) $normalizedValue;
        continue;
    }

    $characterCount = preg_match_all('/./us', $value);
    if ($characterCount === false || $characterCount > $field['maxLength']) {
        $errors[] = "ข้อมูล{$inputName}ยาวเกิน {$field['maxLength']} ตัวอักษรหรือมีรูปแบบไม่ถูกต้อง";
        continue;
    }

    $values[$field['column']] = $value;
}

if (empty($values['Name th'])) {
    $errors[] = 'กรุณากรอกชื่อ-นามสกุลภาษาไทย';
}

if ($errors !== []) {
    respond(422, 'กรุณาตรวจสอบข้อมูล', implode(' และ ', $errors));
}

$columns = array_keys($values);
$quotedColumns = array_map(
    static fn (string $column): string => '`' . str_replace('`', '``', $column) . '`',
    $columns
);
$placeholders = implode(', ', array_fill(0, count($columns), '?'));
$sql = 'INSERT INTO `student_info` (' . implode(', ', $quotedColumns) . ') VALUES (' . $placeholders . ')';

try {
    require __DIR__ . '/connect_db.php';
    $statement = $pdo->prepare($sql);
    $statement->execute(array_values($values));
} catch (PDOException $exception) {
    error_log('Student registration database error: ' . $exception->getMessage());
    respond(500, 'บันทึกข้อมูลไม่สำเร็จ', 'เกิดข้อผิดพลาดในการเชื่อมต่อหรือบันทึกข้อมูล กรุณาตรวจสอบการตั้งค่าฐานข้อมูลแล้วลองอีกครั้ง');
}

respond(201, 'สมัครสมาชิกสำเร็จ', 'บันทึกข้อมูลนักศึกษาเรียบร้อยแล้ว');
