<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/allocation_scope.php';
require __DIR__ . '/../middleware/warden_hostel_scope.php';

$failures = 0;
$checks = [
    'MAHCN displays standardized name' =>
        srmsCleanHostelDisplayName('MAHCN', 'MAFFIJUDDIN AHMED HAZARIKA CHATRA NIVAS')
        === 'Mafijuddin Ahmed Hazarika Chatra Nivas',
    'PNGBCN blocks remain separate clean entries' =>
        srmsCleanHostelDisplayName('PNGBCN-C', 'PADMANATH GOHAIN BARUAH CHATRA NIVAS - Block C')
        === 'Padmanath Gohain Baruah Chatra Nivas — Block C',
    'JCN displays standardized name' =>
        srmsCleanHostelDisplayName('JCN', 'JOYMATI CHATRI NIVAS')
        === 'Joymati Chatri Nivas',
    'unknown import suffix is not displayed' =>
        srmsCleanHostelDisplayName(
            'NEW-HOSTEL',
            'New University Hostel (IMP_16ECD2B8E99823EA)'
        ) === 'New University Hostel',
    'unparenthesized migration suffix is not displayed' =>
        srmsCleanHostelDisplayName(
            'NEW-HOSTEL',
            'New University Hostel MIG_16ECD2B8E99823EA'
        ) === 'New University Hostel',
    'selected assigned hostel is authorized' =>
        srmsWardenHostelIdIsAssigned(5, [3, 5]),
    'multiple active assigned hostels are independently authorized' =>
        srmsWardenHostelIdIsAssigned(3, [3, 5, 8])
        && srmsWardenHostelIdIsAssigned(8, [3, 5, 8]),
    'unassigned hostel is rejected' =>
        !srmsWardenHostelIdIsAssigned(9, [3, 5]),
];

$expectedNames = [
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
foreach ($expectedNames as $code => $expectedName) {
    $checks["{$code} uses a clean official display name"] =
        srmsCleanHostelDisplayName($code, 'DATABASE NAME')
        === $expectedName
        && preg_match('/(?:IMP|MIG|IMPORT|MIGRATION)_[A-Z0-9]+/i', $expectedName) !== 1;
}

foreach ($checks as $name => $passed) {
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
    if (!$passed) {
        $failures++;
    }
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
