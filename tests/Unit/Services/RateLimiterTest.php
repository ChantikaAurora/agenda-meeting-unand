<?php

declare(strict_types=1);

namespace app\tests\Unit\Services;

use app\services\RateLimiter;
use Yii;

final class RateLimiterTest extends \Codeception\Test\Unit
{
    protected function _before()
    {
        Yii::$app->cache->flush();
    }

    public function testAllowsUpToMaxAttempts()
    {
        $limiter = new RateLimiter('unit-test-' . uniqid(), 3, 60);

        verify($limiter->allow())->true();
        verify($limiter->allow())->true();
        verify($limiter->allow())->true();
        // Percobaan ke-4 melewati batas.
        verify($limiter->allow())->false();
    }

    public function testHitIncrementsCount()
    {
        $limiter = new RateLimiter('unit-count-' . uniqid(), 5, 60);

        verify($limiter->count())->equals(0);
        $limiter->hit();
        verify($limiter->count())->equals(1);
        $limiter->hit();
        verify($limiter->count())->equals(2);
    }

    public function testTooManyAttempts()
    {
        $limiter = new RateLimiter('unit-toomany-' . uniqid(), 2, 60);

        verify($limiter->tooManyAttempts())->false();
        $limiter->hit();
        $limiter->hit();
        verify($limiter->tooManyAttempts())->true();
    }

    public function testResetClearsCounter()
    {
        $limiter = new RateLimiter('unit-reset-' . uniqid(), 1, 60);

        $limiter->hit();
        $limiter->hit();
        verify($limiter->tooManyAttempts())->true();

        $limiter->reset();
        verify($limiter->count())->equals(0);
        verify($limiter->tooManyAttempts())->false();
    }

    public function testRetryAfterWithinWindow()
    {
        $limiter = new RateLimiter('unit-retry-' . uniqid(), 1, 60);
        $limiter->hit();

        $retry = $limiter->retryAfter();
        verify($retry)->greaterThan(0);
        verify($retry <= 60)->true();
    }

    public function testSeparateKeysAreIndependent()
    {
        $a = new RateLimiter('unit-a-' . uniqid(), 1, 60);
        $b = new RateLimiter('unit-b-' . uniqid(), 1, 60);

        $a->hit();
        $a->hit();

        verify($a->tooManyAttempts())->true();
        verify($b->tooManyAttempts())->false();
    }
}
