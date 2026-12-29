<?php

declare(strict_types=1);

namespace GuzzleHttp\Promise;

/**
 * Promises/A+ implementation that avoids recursion when possible.
 *
 * @see https://promisesaplus.com/
 *
 * @final
 */
class Promise implements PromiseInterface
{
    private const WAIT_LIST_LIMIT = 32;

    private $state = self::PENDING;
    private $result;
    private $cancelFn;
    private $waitFn;
    private $waitList;
    private $handlersBefore = [];
    private $handlers = [];

    /**
     * @param callable $waitFn   Fn that when invoked resolves the promise.
     * @param callable $cancelFn Fn that when invoked cancels the promise.
     */
    public function __construct(
        ?callable $waitFn = null,
        ?callable $cancelFn = null
    ) {
        $this->waitFn = $waitFn;
        $this->cancelFn = $cancelFn;
    }

    public function then(
        ?callable $onFulfilled = null,
        ?callable $onRejected = null
    ): PromiseInterface {
        if ($this->state === self::PENDING) {
            $p = new Promise();
            $p->cancelFn = get_class($this) === self::class ? $this : [$this, 'cancel'];
            $this->handlers[] = [$p, $onFulfilled, $onRejected];
            $p->waitList = isset($this->waitList[self::WAIT_LIST_LIMIT - 1]) ? $this->nestWaitList() : $this->waitList;
            $p->waitList[] = $this;

            return $p;
        }

        if ($this->state === self::FULFILLED) {
            $promise = Create::promiseFor($this->result);

            return $onFulfilled ? $promise->then($onFulfilled) : $promise;
        }

        $rejection = Create::rejectionFor($this->result);

        return $onRejected ? $rejection->then(null, $onRejected) : $rejection;
    }

    public function otherwise(callable $onRejected): PromiseInterface
    {
        return $this->then(null, $onRejected);
    }

    public function wait(bool $unwrap = true)
    {
        $this->waitIfPending();

        if ($this->result instanceof PromiseInterface) {
            return $this->result->wait($unwrap);
        }
        if ($unwrap) {
            if ($this->state === self::FULFILLED) {
                return $this->result;
            }
            // It's rejected so "unwrap" and throw an exception.
            throw Create::exceptionFor($this->result);
        }
    }

    public function getState(): string
    {
        return $this->state;
    }

    public function cancel(): void
    {
        // Recursing would retain a quadratic number of trace frames.
        $promise = $this;
        $chain = [];
        $failure = null;
        try {
            while ($promise->state === self::PENDING) {
                $promise->waitFn = $promise->waitList = null;
                $fn = $promise->cancelFn;
                $promise->cancelFn = null;
                $chain[] = $promise;
                if ($fn instanceof self && get_class($fn) === self::class) {
                    $promise = $fn;
                    continue;
                }
                if ($fn) {
                    $fn();
                }
                break;
            }
        } catch (\Throwable $e) {
            $failure = $e;
        }

        while ($chain) {
            $promise = array_pop($chain);
            try {
                if ($failure !== null) {
                    $reason = $failure;
                    $failure = null;
                    $promise->reject($reason);
                }

                // Reject the promise only if it wasn't rejected in a then callback.
                if ($promise->state === self::PENDING) {
                    $promise->reject(new CancellationException('Promise has been cancelled'));
                }
            } catch (\Throwable $e) {
                $failure = $e;
            }
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    public function resolve($value): void
    {
        $this->settle(self::FULFILLED, $value);
    }

    public function reject($reason): void
    {
        $this->settle(self::REJECTED, $reason);
    }

    private function settle(string $state, $value): void
    {
        if ($this->state !== self::PENDING) {
            // Ignore calls with the same resolution.
            if ($state === $this->state && $value === $this->result) {
                return;
            }
            throw $this->state === $state
                ? new \LogicException("The promise is already {$state}.")
                : new \LogicException("Cannot change a {$this->state} promise to {$state}");
        }

        if ($value === $this) {
            throw new \LogicException('Cannot fulfill or reject a promise with itself');
        }

        // Clear out the state of the promise but stash the handlers.
        $this->state = $state;
        $this->result = $value;
        $handlers = $this->handlers;
        $before = $this->handlersBefore;
        $this->handlers = $this->handlersBefore = null;
        $this->waitList = $this->waitFn = null;
        $this->cancelFn = null;

        if (!$handlers) {
            return;
        }

        if ($value instanceof Promise && State::isPending($value)) {
            // We can just hand our handlers to the next promise. Merging would
            // copy both lists every time, so only the shorter one is moved.
            if ($value->handlers === []) {
                $value->handlers = $handlers;
                $value->handlersBefore = $before;
            } elseif (count($value->handlers) + count($value->handlersBefore) < count($handlers) + count($before)) {
                array_push($before, ...array_reverse($value->handlers), ...$value->handlersBefore);
                $value->handlers = $handlers;
                $value->handlersBefore = $before;
            } else {
                array_push($value->handlers, ...array_reverse($before), ...$handlers);
            }

            return;
        }

        if ($before) {
            $handlers = array_merge(array_reverse($before), $handlers);
        }

        // If the value was not a settled promise or a thenable, then resolve
        // it in the task queue using the correct ID.
        if (!is_object($value) || !method_exists($value, 'then')) {
            $id = $state === self::FULFILLED ? 1 : 2;
            // It's a success, so resolve the handlers in the queue.
            Utils::queue()->add(static function () use ($id, $value, $handlers): void {
                foreach ($handlers as $handler) {
                    self::callHandler($id, $value, $handler);
                }
            });
        } else {
            // Resolve the handlers when the forwarded promise is resolved.
            try {
                $value->then(
                    static function ($value) use (&$handlers): void {
                        foreach ($handlers as $handler) {
                            self::callHandler(1, $value, $handler);
                        }
                    },
                    static function ($reason) use (&$handlers): void {
                        foreach ($handlers as $handler) {
                            self::callHandler(2, $reason, $handler);
                        }
                    }
                );
            } catch (\Throwable $e) {
                Utils::queue()->add(static function () use ($e, $handlers): void {
                    foreach ($handlers as $handler) {
                        self::callHandler(2, $e, $handler);
                    }
                });
                // The thenable may still hold the callbacks.
                $handlers = [];
            }
        }
    }

    /**
     * Call a stack of handlers using a specific callback index and value.
     *
     * @param int   $index   1 (resolve) or 2 (reject).
     * @param mixed $value   Value to pass to the callback.
     * @param array $handler Array of handler data (promise and callbacks).
     */
    private static function callHandler(int $index, $value, array $handler): void
    {
        /** @var PromiseInterface $promise */
        $promise = $handler[0];

        // The promise may have been cancelled or resolved before placing
        // this thunk in the queue.
        if (State::isSettled($promise)) {
            return;
        }

        try {
            if (isset($handler[$index])) {
                /*
                 * If $f throws an exception, then $handler will be in the exception
                 * stack trace. Since $handler contains a reference to the callable
                 * itself we get a circular reference. We clear the $handler
                 * here to avoid that memory leak.
                 */
                $f = $handler[$index];
                unset($handler);
                $promise->resolve($f($value));
            } elseif ($index === 1) {
                // Forward resolution values as-is.
                $promise->resolve($value);
            } else {
                // Forward rejections down the chain.
                $promise->reject($value);
            }
        } catch (\Throwable $reason) {
            // The handler may have settled the promise itself.
            if (State::isPending($promise)) {
                $promise->reject($reason);
            }
        }
    }

    private function nestWaitList(): array
    {
        $waitList = $this->waitList;
        $lists = [];
        if (is_array($waitList[0])) {
            $lists = $waitList[0];
            // array_shift() could run a destructor with the list in its stack trace.
            $waitList = array_slice($waitList, 1);
        }
        if (isset($lists[self::WAIT_LIST_LIMIT - 1])) {
            $lists = [$lists];
        }
        // Full lists are grouped because PHP frees nested arrays recursively.
        $lists[] = $waitList;

        return [$lists];
    }

    private function flattenWaitList(): array
    {
        $levels = [[array_slice($this->waitList, 1)]];
        for ($lists = $this->waitList[0]; is_array($lists[0][0]); $lists = $lists[0]) {
            $levels[] = array_slice($lists, 1);
        }
        $levels[] = $lists;

        return array_merge(...array_merge(...array_reverse($levels)));
    }

    private function waitIfPending(): void
    {
        if ($this->state !== self::PENDING) {
            return;
        } elseif ($this->waitFn) {
            $this->invokeWaitFn();
        } elseif ($this->waitList) {
            $this->invokeWaitList();
        } else {
            // If there's no wait function, then reject the promise.
            $this->reject('Cannot wait on a promise that has '
                .'no internal wait function. You must provide a wait '
                .'function when constructing the promise to be able to '
                .'wait on a promise.');
        }

        Utils::queue()->run();

        /** @psalm-suppress RedundantCondition */
        if ($this->state === self::PENDING) {
            $this->reject('Invoking the wait callback did not resolve the promise');
        }
    }

    private function invokeWaitFn(): void
    {
        try {
            $wfn = $this->waitFn;
            $this->waitFn = null;
            $wfn(true);
        } catch (\Throwable $reason) {
            if ($this->state === self::PENDING) {
                // The promise has not been resolved yet, so reject the promise
                // with the exception.
                $this->reject($reason);
            } else {
                // The promise was already resolved, so there's a problem in
                // the application.
                throw $reason;
            }
        }
    }

    private function invokeWaitList(): void
    {
        $waitList = is_array($this->waitList[0]) ? $this->flattenWaitList() : $this->waitList;
        $this->waitList = null;

        foreach ($waitList as $result) {
            do {
                $result->waitIfPending();
                $result = $result->result;
            } while ($result instanceof Promise);

            if ($result instanceof PromiseInterface) {
                $result->wait(false);
            }
        }
    }
}
