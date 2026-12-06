<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function challenge(string $page): array
    {
        $html=$this->get($page)->assertOk()->getContent();
        $this->assertSame(1,preg_match('/name="challenge_id" value="([a-f0-9]{48})"/',$html,$id));
        $this->assertSame(1,preg_match('/What is (\d+) \+ (\d+)\?/',$html,$question));
        // Laravel feature requests do not automatically carry the response session cookie.
        $this->withCookie(config('session.cookie'),session()->getId());
        $this->travel(3)->seconds();
        return ['challenge_id'=>$id[1],'challenge_answer'=>(string)((int)$question[1]+(int)$question[2])];
    }
}
