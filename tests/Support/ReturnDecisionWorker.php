<?php

use App\Models\ReturnCase;
use App\Models\User;
use App\Services\Returns\ClientReturns;
use App\Services\Returns\ReturnWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! app()->environment('testing') || config('database.default') !== 'mysql'
    || config('database.connections.mysql.host') !== '127.0.0.1' || (int) config('database.connections.mysql.port') !== 33685
    || ! in_array(config('database.connections.mysql.database'), ['wms_u07_returns_test', 'wms_u07_returns_race'], true) || config('database.connections.mysql.url')) {
    throw new RuntimeException('Este ensayo exige el MySQL local aislado de devoluciones del Hilo 5.');
}
$actor = User::query()->findOrFail($argv[1]);
$decision = json_decode(base64_decode($argv[3], true), true, flags: JSON_THROW_ON_ERROR);
try {
    if (($argv[4] ?? '') === 'portal') {
        $case = app(ClientReturns::class)->request($actor, (int) $argv[2], $decision['lines'], 'Laboratorio', $decision['key']);
        echo $case['public_id'];
    } else {
        $case = ReturnCase::query()->findOrFail($argv[2]);
        if (($argv[4] ?? '') === 'web') {
            config(['session.driver' => 'array']);
            auth()->guard('web')->setUser($actor);
            $http = app(HttpKernel::class);
            $request = Request::create('/devoluciones/'.$case->id.'/acciones/decide', 'POST', $decision);
            $response = $http->handle($request);
            $http->terminate($request, $response);
            echo $response->getStatusCode();

            return;
        }

        app(ReturnWorkflow::class)->execute($actor, $case, 'decide', $decision);
        echo 'accepted';
    }
} catch (ValidationException $exception) {
    echo 'rejected: '.$exception->validator->errors()->first();
}
