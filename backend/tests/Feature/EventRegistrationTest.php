<?php

/**
 * RSVP registration for events (POST/DELETE /api/events/{id}/register).
 * Each test uses its own seeded event, because the database is only reset
 * once per test class.
 */
final class EventRegistrationTest extends WebTestCase
{
    private function register(int $eventId): array
    {
        return $this->post("api/events/$eventId/register");
    }

    private function cancel(int $eventId): array
    {
        return $this->request('DELETE', "api/events/$eventId/register");
    }

    private function isRegistered(int $eventId): bool
    {
        return $this->get("api/events/$eventId")['json']['event']['is_registered'];
    }

    public function test_a_student_registers_and_cancels(): void
    {
        $this->signIn('student@example.org');
        $id = $this->idOf('events', 'Pitch Clinic: Tell Your Story in 3 Minutes');
        $this->assertFalse($this->isRegistered($id));

        $registered = $this->register($id);
        $this->assertSame(200, $registered['status'], $registered['body']);
        $this->assertTrue($registered['json']['is_registered']);
        $this->assertSame(1, $registered['json']['registered_count']);
        $this->assertTrue($this->isRegistered($id));

        // Registering twice does not take a second spot.
        $again = $this->register($id);
        $this->assertSame(200, $again['status']);
        $this->assertSame(1, $again['json']['registered_count']);

        $cancelled = $this->cancel($id);
        $this->assertSame(200, $cancelled['status']);
        $this->assertFalse($cancelled['json']['is_registered']);
        $this->assertSame(0, $cancelled['json']['registered_count']);
        $this->assertSame('Your registration has been cancelled.', $cancelled['json']['message']);
        $this->assertFalse($this->isRegistered($id));

        $this->assertSame('You were not registered for this event.', $this->cancel($id)['json']['message']);
    }

    public function test_a_full_event_refuses_registrations_until_a_spot_frees_up(): void
    {
        $id = $this->idOf('events', 'Intro to Web Development Workshop');
        $this->database()->prepare('UPDATE events SET capacity = 1 WHERE id = ?')->execute([$id]);

        $this->signIn('student@example.org');
        $this->assertSame(200, $this->register($id)['status']);

        // A student from the other campus (the event is public) finds it full.
        $this->signOut();
        $this->signIn('riverside@example.org');
        $full = $this->register($id);
        $this->assertSame(409, $full['status']);
        $this->assertSame('Sorry, this event is full.', $full['json']['error']);

        // Once the first student cancels, the spot is free again.
        $this->signOut();
        $this->signIn('student@example.org');
        $this->cancel($id);
        $this->signOut();
        $this->signIn('riverside@example.org');
        $this->assertSame(200, $this->register($id)['status']);
    }

    public function test_only_rsvp_events_that_have_not_ended_take_registrations(): void
    {
        $this->signIn('student@example.org');

        $open = $this->register($this->idOf('events', 'Paper Reading Group: Machine Learning for Health'));
        $this->assertSame(400, $open['status']);
        $this->assertSame('This event does not require registration.', $open['json']['error']);

        $id = $this->idOf('events', 'Women in Tech Career Panel');
        $this->database()->prepare(
            'UPDATE events SET starts_at = UTC_TIMESTAMP() - INTERVAL 3 HOUR, ends_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR WHERE id = ?'
        )->execute([$id]);
        $ended = $this->register($id);
        $this->assertSame(400, $ended['status']);
        $this->assertSame('Registration for this event has closed.', $ended['json']['error']);
    }

    public function test_hidden_events_cannot_be_registered_for(): void
    {
        $this->signIn('student@example.org');
        // Campus-only event of a Riverside organization; this student is on Hillside.
        $this->assertSame(404, $this->register($this->idOf('events', 'Podcast Production Training'))['status']);
        // Still waiting for an admin to approve it.
        $this->assertSame(404, $this->register($this->idOf('events', 'Coastal Clean-up Trip'))['status']);
    }

    public function test_only_signed_in_students_can_register(): void
    {
        $id = $this->idOf('events', 'Robot Build Day');
        $this->assertSame(401, $this->register($id)['status']);

        $this->signIn('rep@example.org');
        $this->assertSame(403, $this->register($id)['status']);
        $this->assertSame(403, $this->cancel($id)['status']);
    }

    public function test_the_migration_adds_the_table_to_an_existing_database(): void
    {
        // A database created before registrations existed: signed-in pages fail.
        $pdo = $this->database();
        $pdo->exec('DROP TABLE event_registrations');
        $this->signIn('student@example.org');
        $this->assertSame(500, $this->get('api/dashboard')['status']);

        // Running the migration fixes it, and running it a second time is harmless.
        $migration = file_get_contents(__DIR__ . '/../../database/migrations/2026-12-02-event-registrations.sql');
        $pdo->exec($migration);
        $pdo->exec($migration);
        $this->assertSame(200, $this->get('api/dashboard')['status']);
        $this->assertSame(200, $this->register($this->idOf('events', 'Mock Interview Evening'))['status']);
    }
}
