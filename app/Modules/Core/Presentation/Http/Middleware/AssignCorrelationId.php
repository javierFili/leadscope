<?php

namespace App\Modules\Core\Presentation\Http\Middleware;

use App\Modules\Core\Support\CorrelationContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignCorrelationId
{
    public function __construct(private readonly CorrelationContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $incoming = (string) $request->header('X-Correlation-Id');
        $id = Str::isUuid($incoming) ? $incoming : (string) Str::uuid();
        $this->context->set($id);

        $response = $next($request);
        $response->headers->set('X-Correlation-Id', $id);

        return $response;
    }
}
