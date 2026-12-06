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
        $this->get('/login')->assertOk();
        $this->withCookie(config('session.cookie'),session()->getId());
        $data=$this->getJson('/form-challenge?purpose=login&mode=text')->assertOk()->json();
        preg_match('/What is (\d+) \+ (\d+)\?/',$data['question'],$question);
        $this->postJson('/login',['challenge_id'=>$data['id'],'challenge_answer'=>(string)((int)$question[1]+(int)$question[2])])->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
    }

    public function test_image_challenge_is_png_and_validates_case_insensitively(): void
    {
        $code=null;
        $renderer=\Mockery::mock(\App\Portal\CaptchaImage::class);
        $renderer->shouldReceive('png')->once()->andReturnUsing(function($value)use(&$code){
            $code=$value;
            return (new \App\Portal\CaptchaImage())->png($value);
        });
        $this->app->instance(\App\Portal\CaptchaImage::class,$renderer);
        $data=$this->getJson('/form-challenge?purpose=login&mode=image')->assertOk()->json();
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/',$code);
        $this->assertSame(['id','mode','image','question'],array_keys($data));
        $this->assertNull($data['question']);
        $png=base64_decode($data['image'],true);
        $this->assertSame("\x89PNG\r\n\x1a\n",substr($png,0,8));
        $this->assertSame([300,88],array_slice(getimagesizefromstring($png),0,2));
        $this->withCookie(config('session.cookie'),session()->getId());
        $this->travel(3)->seconds();
        $payload=['challenge_id'=>$data['id'],'challenge_answer'=>strtolower($code)];
        $this->postJson('/login',$payload)->assertUnprocessable()->assertJsonValidationErrors('email')->assertJsonMissingValidationErrors('challenge_answer');
        $this->postJson('/login',$payload)->assertUnprocessable()->assertJsonValidationErrors('challenge_answer');
    }
}
