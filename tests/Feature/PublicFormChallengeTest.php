<?php
namespace Tests\Feature;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

class PublicFormChallengeTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
    }

    public function test_all_public_posts_require_challenge(): void
    {
        Notification::fake();
        foreach(['/login','/register','/forgot-password','/reset-password','/join'] as $path){
            $this->postJson($path,[])->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
        }
        $this->assertDatabaseCount('users',0);
        Notification::assertNothingSent();
    }

    public function test_wrong_answer_is_consumed_and_purpose_is_bound(): void
    {
        $challenge=$this->challenge('/login');
        $this->postJson('/register',$challenge)->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
        $this->postJson('/login',array_replace($challenge,['challenge_answer'=>'999']))->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
        $this->postJson('/login',$challenge)->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
    }

    public function test_expired_challenge_and_honeypot_are_rejected(): void
    {
        $challenge=$this->challenge('/login');
        $this->travel(5)->minutes();
        $this->postJson('/login',$challenge)->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
        $challenge=$this->challenge('/login');
        $this->postJson('/login',$challenge+['website_url'=>'spam'])->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
        $this->postJson('/login',$challenge)->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
    }

    public function test_challenge_cannot_be_replayed_after_successful_validation(): void
    {
        $challenge=$this->challenge('/login');
        // Correct challenge reaches the normal login field validation.
        $this->postJson('/login',$challenge)->assertUnprocessable()->assertJsonValidationErrors('email')->assertJsonMissingValidationErrors('challenge_answer');
        $this->postJson('/login',$challenge)->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
    }

    public function test_too_fast_submission_is_rejected(): void
    {
        $html=$this->get('/login')->assertOk()->getContent();
        $this->withCookie(config('session.cookie'),session()->getId());
        preg_match('/name="challenge_id" value="([a-f0-9]{48})"/',$html,$id);
        preg_match('/What is (\d+) \+ (\d+)\?/',$html,$question);
        $this->postJson('/login',['challenge_id'=>$id[1],'challenge_answer'=>(string)((int)$question[1]+(int)$question[2])])->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
    }
}
