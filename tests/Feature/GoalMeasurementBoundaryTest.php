<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use App\Modules\Goals\Contracts\GoalMeasurementReader;
use App\Portal\BusinessGoals;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class GoalMeasurementBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_measurements_are_tenant_scoped_and_distinguish_no_source_from_zero(): void
    {
        $a = Organization::create(['name'=>'A','slug'=>'a']);
        $b = Organization::create(['name'=>'B','slug'=>'b']);
        $reader = app(GoalMeasurementReader::class);
        $now = new \DateTimeImmutable('2026-12-06T12:00:00Z');
        self::assertSame(['observed_value'=>null,'coverage'=>'no_source'], $reader->measure($a->id,'completed_tasks',$now));
        $project = DB::table('projects')->insertGetId(['organization_id'=>$b->id,'name'=>'Foreign','status'=>'active']);
        self::assertSame(['observed_value'=>null,'coverage'=>'no_source'], $reader->measure($a->id,'completed_tasks',$now));
        self::assertSame(['observed_value'=>0,'coverage'=>'observed_records'], $reader->measure($b->id,'completed_tasks',$now));
        DB::table('projects')->where('id',$project)->update(['status'=>'archived']);
        self::assertSame(['observed_value'=>null,'coverage'=>'no_source'], $reader->measure($b->id,'completed_tasks',$now));
    }

    public function test_unauthorized_actor_is_rejected_before_read_port_is_called(): void
    {
        $org = Organization::create(['name'=>'A','slug'=>'a']);
        $user = new User(['name'=>'Viewer','email'=>'viewer@example.test','password'=>'secure-password-123']);
        $user->organization_id=$org->id;
        $user->role='viewer';
        $user->is_active=true;
        $user->save();
        $reader = \Mockery::mock(GoalMeasurementReader::class);
        $reader->shouldNotReceive('measure');
        $this->app->instance(GoalMeasurementReader::class,$reader);
        try {
            app(BusinessGoals::class)->measure($user,'completed_tasks');
            self::fail('Unauthorized actor was accepted');
        } catch (HttpException $exception) {
            self::assertSame(403,$exception->getStatusCode());
        }
    }

    public function test_unknown_metric_fails_closed_at_adapter_boundary(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(GoalMeasurementReader::class)->measure(1,'unsupported',new \DateTimeImmutable());
    }
}
