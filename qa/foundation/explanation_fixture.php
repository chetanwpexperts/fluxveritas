<?php
declare(strict_types=1);

use App\Modules\Explanation\Domain\ExplanationComposer;

$root = dirname(__DIR__, 2);
if (getenv('APP_ENV') !== 'testing' || file_exists($root.'/.env')) {
    throw new RuntimeException('Disposable explanation fixture only');
}
require $root.'/vendor/autoload.php';

$data = json_decode(stream_get_contents(STDIN, 262144), true, 512, JSON_THROW_ON_ERROR);
$cases = $data['cases'];
if (count($cases) > 300) {
    throw new RuntimeException('Explanation fixture case budget');
}

$result = ['cases' => []];
foreach ($cases as $case) {
    $claim = [
        'identity' => $case['claim']['identity'], 'statement' => $case['claim']['statement'],
        'status' => $case['claim']['status'], 'evidence_state' => $case['claim']['evidence_state'],
        'evidence_counts' => $case['claim']['evidence_counts'],
    ];
    $composed = ExplanationComposer::compose($claim, $case['links'], $case['reliability'], $case['adjudication']);
    $result['cases'][] = [
        'conclusion' => $composed['conclusion'],
        'confidence_summary' => $composed['confidence_summary'],
        'evidence' => $composed['evidence'],
        'adjudication' => $composed['adjudication'],
        'narrative' => $composed['narrative'],
    ];
}
echo json_encode($result, JSON_THROW_ON_ERROR);
