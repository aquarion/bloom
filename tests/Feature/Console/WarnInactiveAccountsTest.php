<?php

use App\Mail\InactivityWarning;
use App\Models\User;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

test('sends a warning to a user inside the warning window and stamps inactivity_warning_sent_at', function () {
    Mail::fake();

    $user = User::factory()->create([
        'last_active_at' => now()->subDays(85),
        'inactivity_warning_sent_at' => null,
    ]);

    $this->artisan('accounts:warn-inactive')->assertExitCode(0);

    Mail::assertSent(InactivityWarning::class, fn ($mail) => $mail->hasTo($user->email));
    expect($user->fresh()->inactivity_warning_sent_at)->not->toBeNull();
});

test('does not resend once inactivity_warning_sent_at is already set', function () {
    Mail::fake();

    User::factory()->create([
        'last_active_at' => now()->subDays(85),
        'inactivity_warning_sent_at' => now()->subDay(),
    ]);

    $this->artisan('accounts:warn-inactive');

    Mail::assertNothingSent();
});

test('does not warn a user who is still within the active window', function () {
    Mail::fake();

    User::factory()->create([
        'last_active_at' => now()->subDays(10),
        'inactivity_warning_sent_at' => null,
    ]);

    $this->artisan('accounts:warn-inactive');

    Mail::assertNothingSent();
});

test('does not warn a user already past the tombstone threshold', function () {
    Mail::fake();

    User::factory()->create([
        'last_active_at' => now()->subDays(95),
        'inactivity_warning_sent_at' => null,
    ]);

    $this->artisan('accounts:warn-inactive');

    Mail::assertNothingSent();
});

test('warns exactly at the 83-day boundary', function () {
    Mail::fake();

    $user = User::factory()->create([
        'last_active_at' => now()->subDays(83),
        'inactivity_warning_sent_at' => null,
    ]);

    $this->artisan('accounts:warn-inactive');

    Mail::assertSent(InactivityWarning::class, fn ($mail) => $mail->hasTo($user->email));
});

test('does not warn a user with no last_active_at at all', function () {
    Mail::fake();

    User::factory()->create([
        'last_active_at' => null,
        'inactivity_warning_sent_at' => null,
    ]);

    $this->artisan('accounts:warn-inactive');

    Mail::assertNothingSent();
});

test('warns all eligible users in a single run without skipping any due to offset pagination', function () {
    Mail::fake();

    $users = User::factory()->count(3)->create([
        'last_active_at' => now()->subDays(85),
        'inactivity_warning_sent_at' => null,
    ]);

    $this->artisan('accounts:warn-inactive')->assertExitCode(0);

    foreach ($users as $user) {
        Mail::assertSent(InactivityWarning::class, fn ($mail) => $mail->hasTo($user->email));
        expect($user->fresh()->inactivity_warning_sent_at)->not->toBeNull();
    }
    Mail::assertSent(InactivityWarning::class, 3);
});

test('a mail failure for one user is logged but does not stop remaining users from being warned', function () {
    Log::spy();

    $failingUser = User::factory()->create([
        'email' => 'fails@example.com',
        'last_active_at' => now()->subDays(85),
        'inactivity_warning_sent_at' => null,
    ]);
    $okUser = User::factory()->create([
        'email' => 'ok@example.com',
        'last_active_at' => now()->subDays(85),
        'inactivity_warning_sent_at' => null,
    ]);

    $okPendingMail = Mockery::mock();
    $okPendingMail->shouldReceive('send')->once();

    Mail::shouldReceive('to')->with('fails@example.com')->once()->andThrow(new RuntimeException('SMTP down'));
    Mail::shouldReceive('to')->with('ok@example.com')->once()->andReturn($okPendingMail);

    $this->artisan('accounts:warn-inactive')->assertExitCode(0);

    expect($failingUser->fresh()->inactivity_warning_sent_at)->toBeNull();
    expect($okUser->fresh()->inactivity_warning_sent_at)->not->toBeNull();

    Log::shouldHaveReceived('error')
        ->with('Failed to send inactivity warning email', Mockery::on(fn ($context) => $context['user_id'] === $failingUser->id))
        ->once();
});

test('does not warn a user who comes back after the run has selected them', function () {
    $first = User::factory()->create(['last_active_at' => now()->subDays(85)]);
    $returning = User::factory()->create(['last_active_at' => now()->subDays(85)]);
    $recipients = [];

    // Both users are loaded together, so warning the first is a chance for the
    // second to become active before the command reaches them.
    Event::listen(function (MessageSending $event) use ($returning, &$recipients): void {
        $recipients[] = $event->message->getTo()[0]->getAddress();
        User::whereKey($returning->id)->update(['last_active_at' => now()]);
    });

    $this->artisan('accounts:warn-inactive')->assertSuccessful();

    expect($recipients)->toBe([$first->email]);
    expect($returning->fresh()->inactivity_warning_sent_at)->toBeNull();
});

test('does not mark a user as warned if they come back while the email is sending', function () {
    $user = User::factory()->create(['last_active_at' => now()->subDays(85)]);

    Event::listen(function (MessageSending $event) use ($user): void {
        User::whereKey($user->id)->update(['last_active_at' => now()]);
    });

    $this->artisan('accounts:warn-inactive')->assertSuccessful();

    expect($user->fresh()->inactivity_warning_sent_at)->toBeNull();
});
