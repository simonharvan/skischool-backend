<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * env() returns null once `config:cache` has run, so it may only be used in config/.
 */
class NoEnvOutsideConfigTest extends TestCase
{
    public function test_app_code_does_not_call_env()
    {
        $offenders = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../app'));
        foreach ($iterator as $file) {
            if ($file->getExtension() === 'php' && preg_match('/\benv\(/', file_get_contents($file->getPathname()))) {
                $offenders[] = $file->getPathname();
            }
        }

        $this->assertSame([], $offenders);
    }
}
