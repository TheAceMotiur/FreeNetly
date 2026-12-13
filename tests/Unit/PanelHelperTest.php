<?php

namespace Tests\Unit;

use App\Services\PanelHelper;
use PHPUnit\Framework\TestCase;

class PanelHelperTest extends TestCase
{
    public function test_it_keeps_the_first_three_lines_of_the_helper_output(): void
    {
        $summary = PanelHelper::summary("Error: the site does not exist.\n\nTry again.\nMore text.");

        $this->assertSame('Error: the site does not exist. Try again. More text.', $summary);
    }

    public function test_it_cuts_a_long_helper_output(): void
    {
        $summary = PanelHelper::summary(str_repeat('a', 400));

        $this->assertSame(300, mb_strlen($summary));
        $this->assertStringEndsWith('...', $summary);
    }

    public function test_it_returns_an_empty_text_for_an_empty_output(): void
    {
        $this->assertSame('', PanelHelper::summary("  \n\n "));
    }
}
