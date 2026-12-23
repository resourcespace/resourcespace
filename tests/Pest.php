<?php

declare(strict_types=1);

/**
 *  Configuration file
 *
 * {@see https://pestphp.com/docs/configuring-tests}
 */

use Montala\ResourceSpace\Tests\ResourceSpaceBootTestCase;
use Montala\ResourceSpace\Tests\ResourceSpaceBrowserTestCase;
use Montala\ResourceSpace\Tests\ResourceSpaceTestCase;
use Pest\Contracts\TestCaseMethodFilter;
use Pest\Factories\TestCaseMethodFactory;
use Pest\TestSuite;

/*
 |--------------------------------------------------------------------------
 | Test Case
 |--------------------------------------------------------------------------
 |
 | The closure you provide to your test functions is always bound to a specific PHPUnit test
 | case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
 | need to change it using the "pest()" function to bind different classes or traits.
 |
 */

// Apply the equivalent of flaky(4) to core and plugin tests as they are registered.
TestSuite::getInstance()->tests->addTestCaseMethodFilter(new class implements TestCaseMethodFilter {
    /**
     * @param TestCaseMethodFactory $factory Test definition, including any explicit attempt limit.
     * @return bool Always include the test for normal suite selection.
     */
    public function accept(TestCaseMethodFactory $factory): bool
    {
        $factory->flakyTries ??= 4;
        return true;
    }
});

// Pest runs setup again on the same test instance. Keep recovered failures visible in the run log.
$attempts = new WeakMap();
$log_retry = function () use ($attempts): void {
    $attempts[$this] = ($attempts[$this] ?? 0) + 1;
    if ($attempts[$this] > 1) {
        testLog(sprintf('Retrying %s (attempt %d)', $this->getPrintableTestCaseMethodName(), $attempts[$this]));
    }
};

pest()
    ->extend(ResourceSpaceTestCase::class)
    ->beforeEach($log_retry)
    ->group('unit')
    ->in('Unit', '../plugins/*/tests/Unit');

pest()
    ->extend(ResourceSpaceBootTestCase::class)
    ->beforeEach($log_retry)
    ->group('integration')
    ->in('Integration', '../plugins/*/tests/Integration');

pest()
    ->extend(ResourceSpaceBrowserTestCase::class)
    ->beforeEach($log_retry)
    ->group('browser')
    ->in('Browser', '../plugins/*/tests/Browser');

/*
 |--------------------------------------------------------------------------
 | Browser (E2E) testing
 |--------------------------------------------------------------------------
 |
 | {@see https://pestphp.com/docs/browser-testing}
 |
 */
pest()
    ->browser()
    ->withHost('127.0.0.1')
    ->timeout(20_000);

/*
 |--------------------------------------------------------------------------
 | Expectations
 |--------------------------------------------------------------------------
 |
 | When you're writing tests, you often need to check that values meet certain conditions. The
 | "expect()" function gives you access to a set of "expectations" methods that you can use
 | to assert different things. Of course, you may extend the Expectation API at any time.
 |
 */

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
 |--------------------------------------------------------------------------
 | Functions
 |--------------------------------------------------------------------------
 |
 | While Pest is very powerful out-of-the-box, you may have some testing code specific to your
 | project that you don't want to repeat in every file. Here you can also expose helpers as
 | global functions to help you to reduce the number of lines of code in your test files.
 |
 */

include_once dirname(__DIR__) . '/include/test_functions.php';

function testLog(string $message): void
{
    fwrite(STDERR, sprintf("[%s] %s\n", date('H:i:s'), $message));
}

/**
 * Write the active Pest case and dataset to stderr before it runs.
 *
 * @param PHPUnit\Framework\TestCase $test Current integration or browser case
 */
function logTestStart(PHPUnit\Framework\TestCase $test): void
{
    $class = (new ReflectionClass($test))->getShortName();
    $name = method_exists($test, 'getPrintableTestCaseMethodName')
        ? $test->getPrintableTestCaseMethodName()
        : $test->nameWithDataSet();
    testLog($class . ' > ' . $name);
}

/**
 * Generate a random hexadecimal UID of the specified length for use in tests.
 *
 * Useful for avoiding collisions with existing test data when running tests without setup and teardown.
 *
 * @param int $length Length of the generated UID
 */
function generateRandomTestID(int $length): string
{
    if ($length % 2 !== 0) {
        throw new InvalidArgumentException('$length must be an even number.');
    }

    return bin2hex(random_bytes($length / 2));
}

/**
 * Get the full path of a test fixture.
 *
 * @param string $path Relative file path
 */
function testFixture(string $path, string $type = 'Files'): string
{
    $path = sprintf('%s/tests/Fixtures/%s/%s', RESOURCESPACE_BASE_PATH, $type, ltrim($path, '/'));

    expect($path)->toBeFile();

    return $path;
}
