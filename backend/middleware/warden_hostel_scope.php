<?php

declare(strict_types=1);

function srmsCleanHostelDisplayName(string $hostelCode, string $hostelName): string
{
    $officialNames = [
        'AHCN' => 'Aideo Handique Chatri Nivas',
        'AHCN-NEW' => 'Aideo Handique Chatri Nivas (New)',
        'APDCN' => 'Amal Prabha Das Chatri Nivas',
        'GPDCN' => 'Guru Prasad Das Chatra Nivas',
        'JCN' => 'Joymati Chatri Nivas',
        'LGMGCN' => 'Leela Gogoi Memorial Gobeshak Chatra Nivas',
        'MAHCN' => 'Mafijuddin Ahmed Hazarika Chatra Nivas',
        'MRGCN' => 'Mamoni Raisom Goswami Chatri Nivas',
        'MDCN' => 'Maniram Dewan Chatra Niwas',
        'MBCN' => 'Miles Bronson Chatra Nivas',
        'NBDCN' => 'Nalinibala Devi Chatri Nivas',
        'NRSGH' => 'New Research Scholars Girls Hostel',
        'PKGWH' => "Padmakumari Gohain Women's Hostel",
        'PNGBCN-A' => 'Padmanath Gohain Baruah Chatra Nivas — Block A',
        'PNGBCN-B' => 'Padmanath Gohain Baruah Chatra Nivas — Block B',
        'PNGBCN-C' => 'Padmanath Gohain Baruah Chatra Nivas — Block C',
        'PDCN' => 'Pushpalata Das Chatri Nivas',
        'SLBCN' => 'Swaranalata Baruah Chatri Nivas',
    ];

    $code = strtoupper(trim($hostelCode));
    if (isset($officialNames[$code])) {
        return $officialNames[$code];
    }

    $name = preg_replace('/\s+/', ' ', trim($hostelName)) ?? trim($hostelName);
    $name = preg_replace(
        '/\s*(?:\(\s*)?(?:(?:IMP|MIG|IMPORT|MIGRATION)_[A-Z0-9]+|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})(?:\s*\))?\s*$/i',
        '',
        $name
    ) ?? $name;

    return ucwords(strtolower(trim($name)));
}

/**
 * Returns active, in-date WARDEN assignments for an active staff account.
 *
 * @return array<int, array{hostel_id:int, hostel_name:string, hostel_type:string}>
 */
function srmsGetActiveWardenHostelAssignments(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        "SELECT DISTINCT h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type
         FROM warden_assignments wa
         INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
         INNER JOIN hostels h ON h.hostel_id = wa.hostel_id
         WHERE sp.user_id = :user_id
           AND sp.status = 'ACTIVE'
           AND wa.assignment_type = 'WARDEN'
           AND wa.status = 'ACTIVE'
           AND wa.start_date <= CURRENT_DATE
           AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
           AND h.status = 'ACTIVE'
         ORDER BY h.hostel_name"
    );
    $statement->execute([':user_id' => $userId]);

    $assignments = $statement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($assignments as &$assignment) {
        $assignment = [
            'hostel_id' => (int) $assignment['hostel_id'],
            'hostel_name' => srmsCleanHostelDisplayName(
                (string) $assignment['hostel_code'],
                (string) $assignment['hostel_name'],
            ),
            'hostel_type' => (string) $assignment['hostel_type'],
        ];
    }
    unset($assignment);

    return $assignments;
}

/**
 * @param int[] $hostelIds
 */
function srmsWardenHostelIdIsAssigned(int $hostelId, array $hostelIds): bool
{
    return $hostelId > 0 && in_array($hostelId, srmsCleanIds($hostelIds), true);
}
