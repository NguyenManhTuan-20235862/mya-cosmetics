<?php
use App\Http\Middleware\CorrelateApiRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', api: __DIR__.'/../routes/api.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->prepend(\App\Http\Middleware\IsolateStorefrontSession::class);
        $middleware->prepend(CorrelateApiRequest::class);
        $middleware->web(replace: [\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class => \App\Http\Middleware\StorefrontCsrfToken::class]);
        $middleware->statefulApi();
        // No route is named 'login'; send guests on admin web routes to the Filament login page.
        $middleware->redirectGuestsTo(fn () => \Filament\Facades\Filament::getLoginUrl());
        $middleware->prependToPriorityList(\Illuminate\Routing\Middleware\SubstituteBindings::class, \App\Http\Middleware\RequireBackofficeMfa::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->report(function (\Throwable $error) {
            $request = request();
            if (! $request->is('api/*')) {
                return;
            }

            // Also cover exceptions explicitly reported and handled by a controller or job dispatch.
            \Illuminate\Support\Facades\Log::error('api.exception_reported', [
                'request_id' => $request->attributes->get('request_id'),
                'route' => CorrelateApiRequest::routeLabel($request),
                'error_type' => $error::class,
            ]);

            return false;
        });
        $exceptions->shouldRenderJsonWhen(fn ($request, $exception) => $request->is('api/*') || $request->expectsJson());
        $exceptions->respond(function ($response, \Throwable $error, \Illuminate\Http\Request $request) {
            if (!$request->is('api/*')) return $response;
            $request->attributes->set('api_exception_type', $error::class);
            $status=$response->getStatusCode();
            if ($status>=500) return response()->json(['message'=>'Hệ thống tạm thời chưa sẵn sàng. Vui lòng thử lại.','code'=>'SERVICE_UNAVAILABLE'],$status)->header('Cache-Control','no-store');
            if (in_array($status,[401,404,409,419,429],true)) {
                $data=json_decode($response->getContent(),true) ?: [];
                $codes=[401=>'UNAUTHENTICATED',404=>'NOT_FOUND',409=>'CONFLICT',419=>'SESSION_EXPIRED',429=>'RATE_LIMITED'];
                $messages=[401=>'Vui lòng đăng nhập.',404=>'Không tìm thấy dữ liệu hoặc bạn không có quyền xem.',419=>'Phiên đã hết hạn. Hãy tải lại trang.',429=>'Quá nhiều yêu cầu. Vui lòng đợi rồi thử lại.'];
                $response->setContent(json_encode(['message'=>$messages[$status] ?? ($data['message'] ?? 'Dữ liệu đã thay đổi. Hãy kiểm tra lại.'),'code'=>$codes[$status]],JSON_UNESCAPED_UNICODE));
            }
            return $response->header('Cache-Control','no-store');
        });
    })
    ->create();
