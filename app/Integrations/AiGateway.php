<?php
namespace App\Integrations;
use App\Models\IntegrationConnection;
use Illuminate\Support\Facades\Http;
use RuntimeException;
final class AiGateway {
    // Only call via the metered AiExecution service. Fixed endpoints; no fallback.
    public function complete(IntegrationConnection $connection,string $prompt,int $maxTokens): array {
        $definition=ProviderCatalog::AI[$connection->provider]??null;
        if(!$connection->enabled||!$definition||!$connection->credential){throw new RuntimeException('Provider disabled.');}
        if(!in_array($maxTokens,[16,400],true)||strlen($prompt)>4000){throw new RuntimeException('Invalid request limits.');}
        $request=Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false]);
        $payload=['model'=>$connection->model,'messages'=>[['role'=>'user','content'=>$prompt]],'max_tokens'=>$maxTokens];
        if($definition['format']==='anthropic'){
            $request=$request->withHeaders(['x-api-key'=>$connection->credential,'anthropic-version'=>'2023-06-01']);
        }else{$request=$request->withToken($connection->credential);}
        $response=$request->post($definition['url'],$payload);
        if(!$response->successful()||strlen($response->body())>262144){throw new RuntimeException('Provider request failed.');}
        $json=$response->json();
        if($definition['format']==='anthropic'){
            $text=$json['content'][0]['text']??null;
            $input=$json['usage']['input_tokens']??null;$output=$json['usage']['output_tokens']??null;
        }else{
            $text=$json['choices'][0]['message']['content']??null;
            $input=$json['usage']['prompt_tokens']??null;$output=$json['usage']['completion_tokens']??null;
        }
        if(!is_string($text)||trim($text)===''||strlen($text)>16000){throw new RuntimeException('Invalid provider response.');}
        return ['result'=>$text,'input_tokens'=>$this->tokens($input),'output_tokens'=>$this->tokens($output)];
    }
    private function tokens(mixed $value): ?int {return is_int($value)&&$value>=0&&$value<=2147483647?$value:null;}
}
