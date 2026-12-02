<?php

declare(strict_types=1);

use NightWorksIO\MutationGate\Adapter\Process\ErrorOutputLog;
use NightWorksIO\MutationGate\Adapter\Serve\ServedProgress;
use NightWorksIO\MutationGate\Core\Serve\ServeFrame;
use NightWorksIO\MutationGate\Core\Serve\ServeStream;
use NightWorksIO\MutationGate\Tests\Support\Scratch;
use NightWorksIO\MutationGate\Tests\Support\ServedProjects;

/** A served run that throws. */
function servedRunThatThrows(): int
{
    throw new LogicException('the run threw');
}

afterEach(function (): void {
    ServedProjects::left();
    Scratch::sweep();
});

it('says a line to the client its process serves, as a frame of its error output, and nowhere else', function (): void {
    ServedProjects::entered();
    [$listener, $client, $daemon] = ServedProjects::connectedPair();
    $file = sprintf('%s/said.log', Scratch::directory());
    $progress = ServedProgress::orOn(ErrorOutputLog::to($file));

    $answered = ServedProgress::whileServing($daemon, static function () use ($progress): int {
        $progress->say('1 of 2 processes ended');

        return 7;
    });

    expect($answered)->toBe(7)
        ->and(is_file($file))->toBeFalse()
        ->and($client->line())->toBe(ServeFrame::written(ServeStream::Error, "1 of 2 processes ended\n")->line());

    $daemon->closed();
    $client->closed();
    $listener->closed();
});

it('says a line on the log it stands over where its process serves no client: before a run, after one, and after one that threw', function (): void {
    ServedProjects::entered();
    [$listener, $client, $daemon] = ServedProjects::connectedPair();
    $file = sprintf('%s/said.log', Scratch::directory());
    $progress = ServedProgress::orOn(ErrorOutputLog::to($file));

    $progress->say('before');
    ServedProgress::whileServing($daemon, static fn(): int => 0);
    $progress->say('after');

    expect(static fn(): int => ServedProgress::whileServing($daemon, servedRunThatThrows(...)))
        ->toThrow(LogicException::class, 'the run threw');

    $progress->say('after a throw');

    expect(file_get_contents($file))->toBe("before\nafter\nafter a throw\n");

    $daemon->closed();
    $client->closed();
    $listener->closed();
});
