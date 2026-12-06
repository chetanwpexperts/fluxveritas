<?php
namespace Tests;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
abstract class TestCase extends BaseTestCase
{
    protected function challenge(string $page): array
    {
        $html=$this->get($page)->assertOk()->getContent();
        $this->assertStringContainsString('data:image/png;base64,',$html);
        $this->withCookie(config('session.cookie'),session()->getId());
        $purpose=match($page){
            '/login'=>'login','/register'=>'register','/forgot-password'=>'forgot','/join'=>'join',default=>'reset',
        };
        $data=$this->withCredentials()->getJson('/form-challenge?purpose='.$purpose.'&mode=text')->assertOk()->json();
        $this->assertSame(1,preg_match('/What is (\d+) \+ (\d+)\?/',$data['question'],$question));
        $this->travel(3)->seconds();
        return ['challenge_id'=>$data['id'],'challenge_answer'=>(string)((int)$question[1]+(int)$question[2])];
    }
}
