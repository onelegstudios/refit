<?php

declare(strict_types=1);

use Onelegstudios\Refit\Plan\Actions\ShowAvatarInChrome;
use Onelegstudios\Refit\Plan\Report;
use Onelegstudios\Refit\Project\ComponentStyle;
use Onelegstudios\Refit\Project\Project;

function showAvatar(string $source, ?Report $report = null, ?ShowAvatarInChrome $action = null): string
{
    $action ??= new ShowAvatarInChrome;
    $project = new Project(
        root: sys_get_temp_dir(),
        componentStyle: ComponentStyle::SingleFile,
        features: [],
        libraries: [],
        chiselPending: false,
    );

    return (fn (): string => $this->transform(
        $source,
        'resources/views/components/desktop-user-menu.blade.php',
        $project,
        $report ?? new Report,
    ))->call($action);
}

it('gives an avatar the image as a source', function (): void {
    expect(showAvatar('<flux:avatar :initials="auth()->user()->initials()" size="sm" />'))
        ->toBe('<flux:avatar :src="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" size="sm" />');
});

it('gives a profile component the image as an avatar', function (): void {
    // Flux's profile takes the image as `avatar` and passes it to the avatar it
    // renders inside itself as `src`.
    expect(showAvatar('<flux:sidebar.profile :initials="auth()->user()->initials()" />'))
        ->toBe('<flux:sidebar.profile :avatar="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" />')
        ->and(showAvatar('<flux:profile :initials="auth()->user()->initials()" />'))
        ->toBe('<flux:profile :avatar="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" />');
});

it('speaks Sheaf\'s spelling too, since the rename runs ahead of it', function (): void {
    expect(showAvatar('<x-ui.avatar :initials="auth()->user()->initials()" />'))
        ->toBe('<x-ui.avatar :src="auth()->user()->avatarUrl()" :initials="auth()->user()->initials()" />');
});

it('keeps the shape of a tag written across lines', function (): void {
    $source = implode("\n", [
        '            <flux:avatar',
        '                :name="auth()->user()->name"',
        '                :initials="auth()->user()->initials()"',
        '            />',
    ]);

    expect(showAvatar($source))->toBe(implode("\n", [
        '            <flux:avatar',
        '                :name="auth()->user()->name"',
        '                :initials="auth()->user()->initials()"',
        '                :src="auth()->user()->avatarUrl()"',
        '            />',
    ]));
});

it('leaves the initials where they are', function (): void {
    // Both libraries fall back to them when the source is null, which is every
    // user who has not uploaded an image — so one attribute covers both states.
    expect(showAvatar('<flux:avatar :initials="auth()->user()->initials()" />'))
        ->toContain(':initials="auth()->user()->initials()"');
});

it('leaves an avatar drawing somebody else alone', function (string $initials): void {
    $source = '<flux:avatar :initials="'.$initials.'" />';

    expect(showAvatar($source))->toBe($source);
})->with([
    '$member[\'initials\']',
    '$team->initials()',
    'auth()->user()->currentTeam->initials()',
]);

it('leaves an avatar that already names an image alone', function (string $tag): void {
    expect(showAvatar($tag))->toBe($tag);
})->with([
    '<flux:avatar src="/img/me.jpg" :initials="auth()->user()->initials()" />',
    '<flux:avatar :src="$gravatar" :initials="auth()->user()->initials()" />',
    '<flux:profile :avatar="$url" :initials="auth()->user()->initials()" />',
]);

it('leaves a component that is not an avatar alone', function (): void {
    $source = '<flux:menu.item :initials="auth()->user()->initials()" />';

    expect(showAvatar($source))->toBe($source);
});

it('reads an expression written across two lines as the same expression', function (): void {
    $source = implode("\n", [
        '<flux:avatar :initials="auth()->user()',
        '    ->initials()" />',
    ]);

    expect(showAvatar($source))->toContain(':src="auth()->user()->avatarUrl()"');
});

it('says so when it found nothing in the chrome to swap', function (): void {
    $report = new Report;
    $action = new ShowAvatarInChrome;

    showAvatar('<flux:avatar :name="auth()->user()->name" />', $report, $action);

    (fn () => $this->finish($report))->call($action);

    expect(implode("\n", $report->warnings()))
        ->toContain('The chrome still shows initials')
        ->and($report->notes())->toBe([]);
});

it('counts what it swapped, across every file in the sweep', function (): void {
    $report = new Report;
    $action = new ShowAvatarInChrome;

    showAvatar('<flux:sidebar.profile :initials="auth()->user()->initials()" />', $report, $action);
    showAvatar('<flux:avatar :initials="auth()->user()->initials()" />', $report, $action);

    (fn () => $this->finish($report))->call($action);

    expect(implode("\n", $report->notes()))
        ->toContain('shows the uploaded image in 2 place(s)')
        ->and($report->warnings())->toBe([]);
});
