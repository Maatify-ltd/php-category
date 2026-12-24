<?php

// This file deliberately omits strict_types. Scalar coercion follows the
// calling file, so only a weak-mode caller can show what a constructor accepts.

return [
    'construct' => static fn(string $class, array $arguments): object => new $class(...$arguments),
    'call' => static fn(Closure $callable, mixed $argument): mixed => $callable($argument),
];
