<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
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

        $this->renderable(function (TransportExceptionInterface $e, $request) {
            report($e);

            if ($request->expectsJson() || $request->is('api/*')) {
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
    }
}
