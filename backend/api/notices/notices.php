<?php
/**
 * GET  /api/notices/notices.php        — list published notices (all authenticated users)
 * POST /api/notices/notices.php        — create notice (warden/admin)
 */
declare(strict_types=1);
require_once __DIR__ . '/../../middleware/session.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    requireAnySrmsRole(['STUDENT','PARENT','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                        'CHIEF_WARDEN','SYSTEM_ADMIN','VICE_CHANCELLOR','REGISTRAR',
                        'PREFECT','FLOOR_SECRETARY','SECURITY_GUARD','LIBRARY_STAFF',
                        'FACULTY','HOD']);
    $user = getCurrentSrmsUser();
    try {
        $pdo    = getDatabaseConnection();
        $type   = $_GET['type'] ?? '';
        $status = $_GET['status'] ?? (
            array_intersect(['VICE_CHANCELLOR', 'REGISTRAR', 'SYSTEM_ADMIN'], $user['roles']) !== []
                ? ''
                : 'PUBLISHED'
        );
        if (!is_string($type) || !is_string($status)) {
            srmsSessionJson(['success'=>false,'message'=>'Invalid notice filters.'], 400);
        }

        $where  = ['1=1'];
        $params = [];
        if (($user['active_portal'] ?? null) === 'PARENT') {
            $where[] = '(n.publish_date IS NULL OR n.publish_date <= CURRENT_TIMESTAMP)';
            $where[] = '(n.expiry_date IS NULL OR n.expiry_date >= CURRENT_DATE)';
        }
        if ($type !== '') {
            $type = strtoupper($type);
            if (!in_array($type, ['GENERAL', 'HOSTEL', 'ACADEMIC', 'FEE', 'SECURITY', 'EMERGENCY'], true)) {
                srmsSessionJson(['success'=>false,'message'=>'Invalid notice category filter.'], 400);
            }
            $where[] = 'n.notice_type = :tp';
            $params[':tp'] = $type;
        }
        if ($status !== '') {
            $status = strtoupper($status);
            if (!in_array($status, ['DRAFT', 'PUBLISHED', 'EXPIRED', 'ARCHIVED'], true)) {
                srmsSessionJson(['success'=>false,'message'=>'Invalid notice status filter.'], 400);
            }
            $where[] = 'n.status = :st';
            $params[':st'] = $status;
        }

        $sql = "SELECT n.notice_id, n.title, n.content, n.notice_type, n.status,
                       n.publish_date, n.expiry_date, n.created_at,
                       CONCAT(sp.first_name,' ',sp.last_name) AS created_by_name
                FROM notices n
                LEFT JOIN staff_profiles sp ON sp.user_id = n.created_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY n.publish_date DESC
                LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $notices = $stmt->fetchAll();

        srmsSessionJson(['success'=>true,'data'=>$notices,'notices'=>$notices]);
    } catch (Throwable $e) {
        srmsSessionJson(['success'=>false,'message'=>'Failed to load notices.'], 500);
    }
}

if ($method === 'POST') {
    requireAnySrmsRole(['HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN','CHIEF_WARDEN',
                        'SYSTEM_ADMIN','VICE_CHANCELLOR','REGISTRAR']);
    $user = getCurrentSrmsUser();
    requireSrmsCsrfToken();

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) { srmsSessionJson(['success'=>false,'message'=>'Invalid JSON.'], 400); }

    $title      = trim((string)($input['title']       ?? ''));
    $content    = trim((string)($input['content']     ?? ''));
    $noticeType = strtoupper(trim((string)($input['notice_type'] ?? 'GENERAL')));
    $expiry     = trim((string)($input['expiry_date'] ?? '')) ?: null;

    if (!$title || !$content || strlen($title) > 255) {
        srmsSessionJson(['success'=>false,'message'=>'title and content are required.'], 422);
    }

    $validTypes = ['GENERAL','HOSTEL','ACADEMIC','FEE','SECURITY','EMERGENCY'];
    if (!in_array($noticeType, $validTypes, true)) {
        srmsSessionJson(['success'=>false,'message'=>'Invalid notice category.'], 422);
    }
    if ($expiry !== null) {
        $expiryDate = DateTimeImmutable::createFromFormat('!Y-m-d', $expiry);
        if (!$expiryDate || $expiryDate->format('Y-m-d') !== $expiry) {
            srmsSessionJson(['success'=>false,'message'=>'Expiry date must use YYYY-MM-DD.'], 422);
        }
    }

    try {
        $pdo = getDatabaseConnection();
        $ins = $pdo->prepare("INSERT INTO notices (title, content, notice_type, created_by, publish_date, expiry_date, status)
                               VALUES (:t, :c, :nt, :by, NOW(), :ex, 'PUBLISHED')");
        $ins->execute([':t'=>$title,':c'=>$content,':nt'=>$noticeType,':by'=>$user['user_id'],':ex'=>$expiry]);
        srmsSessionJson(['success'=>true,'message'=>'Notice published.','notice_id'=>(int)$pdo->lastInsertId()]);
    } catch (Throwable $e) {
        srmsSessionJson(['success'=>false,'message'=>'Failed to publish notice.'], 500);
    }
}

srmsSessionJson(['success'=>false,'message'=>'Method not allowed.'], 405);
