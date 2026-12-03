<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use OpenTelemetry\API\Trace\Propagation\TraceContextPropagator;
use OpenTelemetry\Context\ContextInterface;

final class OutboxTraceContext
{
    /** @return array{traceparent?: string, tracestate?: string} */
    public static function injectCurrent(): array
    {
        $carrier = [];
        TraceContextPropagator::getInstance()->inject($carrier);

        return $carrier;
    }

    /** @param array{traceparent?: ?string, tracestate?: ?string} $carrier */
    public static function extract(array $carrier): ContextInterface
    {
        return TraceContextPropagator::getInstance()->extract(array_filter(
            $carrier,
            static fn (?string $value): bool => $value !== null && $value !== '',
        ));
    }
}
