<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Goals\Infrastructure\AuthorizedGoalReader;
use App\Modules\Identity\Contracts\ActorContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class AuthorizedGoalReaderTest extends TestCase
{
    use RefreshDatabase;

    public function test_identity_is_rechecked_for_each_read(): void
    {
        $a=Organization::create(['name'=>'A','slug'=>'a']);
        $b=Organization::create(['name'=>'B','slug'=>'b']);
        $user=new User(['name'=>'Owner','email'=>'owner@example.test','password'=>'secure-password-123']);
        $user->organization_id=$a->id;
        $user->role='owner';
        $user->is_active=true;
        $user->save();
        $reader=app(AuthorizedGoalReader::class);
        $context=new ActorContext($a->id,$user->id);
        $now=new \DateTimeImmutable();
        self::assertNull($reader->measure($context,'completed_tasks',$now)->observedValue);
        foreach ([new ActorContext($b->id,$user->id),new ActorContext($a->id,$user->id+1000)] as $invalid) {
            try {
                $reader->measure($invalid,'completed_tasks',$now);
                self::fail('Invalid actor accepted');
            } catch (HttpException $e) {
                self::assertSame(403,$e->getStatusCode());
            }
        }
        $user->role='viewer';
        $user->save();
        try {
            $reader->measure($context,'completed_tasks',$now);
            self::fail('Revoked actor accepted');
        } catch (HttpException $e) {
            self::assertSame(403,$e->getStatusCode());
        }
    }
}
