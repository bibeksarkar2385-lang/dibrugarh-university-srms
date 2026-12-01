<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$projectRoot = dirname(__DIR__, 2);
$hodHtml = file_get_contents($projectRoot . '/SRMS/dashboards/hod.html');
$apiJs = file_get_contents($projectRoot . '/SRMS/assets/js/api.js');
if (!is_string($hodHtml) || !is_string($apiJs)) {
    fwrite(STDERR, "Unable to read the HOD registration sources.\n");
    exit(1);
}

$start = strpos($hodHtml, 'admissionForm.addEventListener("submit"');
$end = $start === false ? false : strpos($hodHtml, '      });', $start);
$handler = $start !== false && $end !== false ? substr($hodHtml, $start, $end - $start) : '';

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$checks, &$failures): void {
    $checks++;
    if (!$passed) {
        $failures++;
    }
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
};

$formCapture = strpos($handler, 'const form = event.currentTarget;');
$firstAwait = strpos($handler, 'await ');
$successCheck = strpos($handler, 'result.status !== "success"');
$reset = strpos($handler, 'form.reset();');
$catch = strpos($handler, '} catch (error) {');
$guard = strpos($handler, 'if (!form || admissionSubmitting) return;');
$request = strpos($handler, 'await S.api.upload("admissionHod", formData)');

$check('captures current form before first asynchronous operation',
    $formCapture !== false && $firstAwait !== false && $formCapture < $firstAwait);
$check('does not dereference event.currentTarget after asynchronous work',
    !str_contains($handler, 'event.currentTarget.reset'));
$check('resets only the captured form after a successful API result is validated',
    $reset !== false && $successCheck !== false && $successCheck < $reset);
$check('prevents duplicate submissions before sending the request',
    $guard !== false && $request !== false && $guard < $request && str_contains($handler, 'button.disabled = true;'));
$check('preserves entered values on failure and displays the API error',
    $catch !== false && $reset !== false && $catch > $reset
        && str_contains($handler, 'errorBox.textContent = admissionErrorMessage(error)')
        && str_contains($hodHtml, 'return error?.message || "Unable to complete the HOD admission request."')
        && str_contains($hodHtml, 'error?.data?.code === "ROLE_ACCESS_DENIED"'));
$check('retains the existing multipart document upload contract',
    str_contains($handler, 'new FormData(form)')
        && str_contains($handler, 'S.api.upload("admissionHod", formData)'));
$check('shared API attaches the session CSRF token to state-changing requests',
    str_contains($apiJs, 'headers["X-CSRF-Token"] = csrfToken'));
$check('requires the server to return student, admission, and sequence identifiers before reset',
    str_contains($handler, 'Number.isSafeInteger(studentId)')
        && str_contains($handler, 'Number.isSafeInteger(admissionId)')
        && str_contains($handler, '!saved.admission_code'));

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
