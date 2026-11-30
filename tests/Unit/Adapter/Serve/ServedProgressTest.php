<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Process\ErrorOutputLog;
use NightWorksIO\MutationGate\Adapter\Serve\ServedProgress;
use NightWorksIO\MutationGate\Core\Serve\ServeFrame;
use NightWorksIO\MutationGate\Core\Serve\ServeStream;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ServedProjects;

afterEach(function (): void {
    ServedProgress::servingNone();
    ServedProjects::left();
    Scratch::sweep();
});

it('says a line to the client its process serves, as a frame of its error output, and nowhere else', function (): void {
    ServedProjects::entered();
    [$listener, $client, $daemon] = ServedProjects::connectedPair();
    $file = sprintf('%s/said.log', Scratch::directory());
    $progress = ServedProgress::orOn(ErrorOutputLog::to($file));

    ServedProgress::serving($daemon);
    $progress->say('1 of 2 processes ended');

    expect($client->line())->toBe(ServeFrame::written(ServeStream::Error, "1 of 2 processes ended\n")->line())
        ->and(is_file($file))->toBeFalse();

    $daemon->closed();
    $client->closed();
    $listener->closed();
});

it('says a line on the log it stands over where its process serves no client, before one and after', function (): void {
    ServedProjects::entered();
    [$listener, $client, $daemon] = ServedProjects::connectedPair();
    $file = sprintf('%s/said.log', Scratch::directory());
    $progress = ServedProgress::orOn(ErrorOutputLog::to($file));

    $progress->say('before');
    ServedProgress::serving($daemon);
    ServedProgress::servingNone();
    $progress->say('after');

    expect(file_get_contents($file))->toBe("before\nafter\n");

    $daemon->closed();
    $client->closed();
    $listener->closed();
});
