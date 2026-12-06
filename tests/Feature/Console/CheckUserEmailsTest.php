<?php

namespace Tests\Feature\Console;

use App\Models\Student;
use App\Models\User;
use App\Support\GmailInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class CheckUserEmailsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_students_and_parents_with_emails_that_cannot_receive_mail(): void
    {
        config(['auth.registration_email_dns' => true]);
        $this->mock(GmailInbox::class)->shouldReceive('isMissing')->andReturnUsing(fn (string $email) => $email === 'ghost@gmail.com');

        $parent = User::factory()->create(['role' => 'parent', 'name' => 'Puan Real', 'email' => 'puan.real@gmail.com']);
        $nur = User::factory()->create(['role' => 'student', 'name' => 'Nur Staff Domain', 'email' => 'nur@olympianscholars.com', 'phone' => '012-3456789']);
        Student::factory()->create(['user_id' => $nur->id, 'parent_user_id' => $parent->id]);
        User::factory()->create(['role' => 'student', 'name' => 'Ghost Gmail', 'email' => 'ghost@gmail.com']);
        User::factory()->create(['role' => 'student', 'name' => 'Typo Gmial', 'email' => 'typo@gmial.com']);
        User::factory()->create(['role' => 'student', 'name' => 'Good Student', 'email' => 'good@gmail.com']);
        User::factory()->create(['role' => 'teacher', 'name' => 'Cikgu Staff', 'email' => 'cikgu@olympianscholars.com']);

        $this->assertSame(0, Artisan::call('emails:check'));
        $output = Artisan::output();

        $this->assertStringContainsString('3 account(s)', $output);
        $this->assertMatchesRegularExpression('/nur@olympianscholars\.com.*012-3456789.*puan\.real@gmail\.com/', $output);
        $this->assertStringContainsString('ghost@gmail.com', $output);
        $this->assertStringContainsString('typo@gmial.com', $output);
        $this->assertStringNotContainsString('good@gmail.com', $output);
        $this->assertStringNotContainsString('cikgu@olympianscholars.com', $output);
    }

    public function test_it_says_so_when_every_email_looks_real(): void
    {
        config(['auth.registration_email_dns' => false]);
        User::factory()->create(['role' => 'student', 'email' => 'good@gmail.com']);

        $this->artisan('emails:check')->expectsOutputToContain('Every email looks real.')->assertSuccessful();
    }
}
