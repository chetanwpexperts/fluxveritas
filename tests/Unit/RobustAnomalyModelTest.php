<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
use App\Portal\RobustAnomalyModel;
final class RobustAnomalyModelTest extends TestCase {
    public function test_fits_history_and_scores_adverse_direction(): void {
        $m=new RobustAnomalyModel();
        $this->assertNull($m->fit(array_fill(0,13,2)));
        $fit=$m->fit(array_fill(0,14,2));
        $this->assertSame(2.0,$fit['center']);$this->assertSame(1.0,$fit['scale']);
        $this->assertTrue($m->score($fit,6,'at_most')['flagged']);
        $this->assertFalse($m->score($fit,6,'at_least')['flagged']);
        $this->assertFalse($m->score($fit,5,'at_most')['flagged']);
        $fit=$m->fit([...array_fill(0,13,10),100000]);
        $this->assertSame(10.0,$fit['center']);
        $this->assertTrue($m->score($fit,5,'at_least')['flagged']);
    }
}
