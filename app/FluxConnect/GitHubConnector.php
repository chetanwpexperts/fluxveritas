<?php
namespace App\FluxConnect;
use App\Models\ToolConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Carbon;
use RuntimeException;
final class GitHubConnector implements Connector {
    public function fetch(ToolConnection $connection): array {
        $resource=$connection->resource;
        if (!preg_match('~\\A[A-Za-z0-9_-]+/[A-Za-z0-9_.-]+\\z~D',$resource) || in_array(explode('/',$resource)[1],['.','..'],true)) {
            throw new RuntimeException('Invalid repository.');
        }
        $response=Http::withToken($connection->credential)->acceptJson()
            ->withHeaders(['X-GitHub-Api-Version'=>'2022-11-28'])
            ->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false])
            ->get('https://api.github.com/repos/'.$resource.'/commits',['per_page'=>30]);
        if (!$response->successful()) { throw new RuntimeException('GitHub request failed.'); }
        $rows=$response->json();
        if (!is_array($rows) || !array_is_list($rows)) { throw new RuntimeException('Invalid GitHub response.'); }
        $events=[];
        foreach ($rows as $row) {
            $sha=$row['sha']??null; $date=$row['commit']['committer']['date']??null;
            if (!is_string($sha)||!preg_match('/\\A[a-f0-9]{40}\\z/i',$sha)||!is_string($date)) {
                throw new RuntimeException('Invalid commit record.');
            }
            $events[]=['external_id'=>strtolower($sha),'kind'=>'commit','occurred_at'=>Carbon::parse($date)->utc(),
                'metadata'=>['repository'=>$resource]];
        }
        return $events;
    }
}
