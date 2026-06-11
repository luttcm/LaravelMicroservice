<?php

namespace App\Jobs\Middleware;

use Illuminate\Support\Facades\Redis;

class RateLimited
{
    /**
     * Обработать задачу
     * @param  callable  $next
     * @param  object  $job
     */
    public function handle(object $job, callable $next): void
    {
        Redis::throttle('notification-send')
            ->allow(50)
            ->every(60)
            ->then(function () use ($job, $next) {
                $next($job);
            }, function () use ($job) {
                $job->release(10);
            });
    }
}
