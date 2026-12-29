<?php declare(strict_types=1);

namespace PhpFuzzer;

use PHPUnit\Framework\TestCase;

class ExitStatusTest extends TestCase {
    private string $dir;

    protected function setUp(): void {
        // The fuzzer writes crash-*.txt files to the working directory.
        $this->dir = sys_get_temp_dir() . '/php-fuzzer-test-' . bin2hex(random_bytes(8));
        mkdir($this->dir);
        mkdir($this->dir . '/corpus');
        file_put_contents($this->dir . '/target.php', <<<'PHP'
            <?php
            $config->setTarget(function(string $input) {
                if (strpos($input, 'crash') !== false) {
                    throw new Error('Bug!');
                }
            });
            PHP);
        file_put_contents($this->dir . '/always_crashes.php', <<<'PHP'
            <?php
            $config->setTarget(function(string $input) {
                throw new Error('Bug!');
            });
            PHP);
        file_put_contents($this->dir . '/good.txt', 'good');
        file_put_contents($this->dir . '/crash.txt', 'crash');
    }

    protected function tearDown(): void {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->dir);
    }

    /** @param string[] $args */
    private function assertExitStatus(int $expected, array $args): void {
        $command = array_merge([PHP_BINARY, __DIR__ . '/../../bin/php-fuzzer'], $args);
        $process = proc_open($command, [1 => ['pipe', 'w']], $pipes, $this->dir);
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame($expected, proc_close($process), $output);
    }

    public function testFuzzWithoutCrash(): void {
        $this->assertExitStatus(0, ['fuzz', '--max-runs', '10', 'target.php', 'corpus']);
    }

    public function testFuzzWithCrash(): void {
        $this->assertExitStatus(1, ['fuzz', '--max-runs', '10', 'always_crashes.php', 'corpus']);
    }

    public function testCrashInCorpus(): void {
        copy($this->dir . '/crash.txt', $this->dir . '/corpus/crash.txt');
        $this->assertExitStatus(1, ['fuzz', '--max-runs', '10', 'target.php', 'corpus']);
        $this->assertExitStatus(1, ['report-coverage', 'target.php', 'corpus', 'coverage']);
    }

    public function testRunSingle(): void {
        $this->assertExitStatus(0, ['run-single', 'target.php', 'good.txt']);
        $this->assertExitStatus(1, ['run-single', 'target.php', 'crash.txt']);
    }

    public function testMinimizeCrash(): void {
        $this->assertExitStatus(0, ['minimize-crash', '--max-runs', '10', 'target.php', 'crash.txt']);
    }
}
