<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (NotFoundHttpException $e, $request) {
            if (! $this->isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'The requested record was not found.',
            ], 404);
        });

        $this->renderable(function (ModelNotFoundException $e, $request) {
            if (! $this->isApiRequest($request)) {
                return null;
            }

            return response()->json([
                'success' => false,
                'message' => 'The requested record was not found.',
            ], 404);
        });

        $this->renderable(function (QueryException $e, $request) {
            if (! $this->isApiRequest($request)) {
                return null;
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to complete that request. Please try again.',
            ], 500);
        });

        $this->renderable(function (TransportExceptionInterface $e, $request) {
            report($e);

            if ($this->isApiRequest($request)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unable to send email right now. Please try again shortly.',
                ], 503);
            }

            return response(
                'Unable to send email right now. Please try again shortly.',
                503
            );
        });

        $this->renderable(function (MethodNotAllowedHttpException $e, $request) {
            if (! $request->is('livewire/update')) {
                return null;
            }

            $previous = url()->previous();
            if ($previous && ! str_contains($previous, '/livewire/update')) {
                return redirect()->to($previous);
            }

            return redirect()->to($request->user() ? route('dashboard') : url('/'));
        });

        $this->renderable(function (Throwable $e, $request) {
            if (! $this->isApiRequest($request)) {
                return null;
            }

            if ($e instanceof ValidationException
                || $e instanceof AuthenticationException
                || $e instanceof AuthorizationException
                || $e instanceof HttpExceptionInterface) {
                return null;
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong. Please try again.',
            ], 500);
        });
    }

    protected function isApiRequest(Request $request): bool
    {
        return $request->expectsJson() || $request->is('api/*');
    }
}
