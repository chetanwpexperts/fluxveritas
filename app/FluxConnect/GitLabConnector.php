<?php
namespace App\FluxConnect;
use App\Models\ToolConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use RuntimeException;
final class GitLabConnector implements Connector {
    public function fetch(ToolConnection $connection): array {
        if (!preg_match('/\\A[1-9][0-9]{0,17}\\z/',$connection->resource)) {
            throw new RuntimeException('Invalid GitLab project ID.');
        }
        $response=Http::withHeaders(['PRIVATE-TOKEN'=>$connection->credential])->acceptJson()
            ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])
            ->get('https://gitlab.com/api/v4/projects/'.$connection->resource.'/repository/commits',['per_page'=>30]);
        if (!$response->successful()) { throw new RuntimeException('GitLab request failed.'); }
        $rows=$response->json();
        if (!is_array($rows)||!array_is_list($rows)||count($rows)>30) { throw new RuntimeException('Invalid GitLab response.'); }
        $events=[];
        foreach ($rows as $row) {
            $sha=$row['id']??null; $date=$row['committed_date']??null;
            if (!is_string($sha)||!preg_match('/\\A[a-f0-9]{40}\\z/i',$sha)||!is_string($date)) {
                throw new RuntimeException('Invalid commit record.');
            }
            $events[]=['external_id'=>strtolower($sha),'kind'=>'commit','occurred_at'=>Carbon::parse($date)->utc(),
                'metadata'=>['project_id'=>$connection->resource]];
        }
        return $events;
    }
}
