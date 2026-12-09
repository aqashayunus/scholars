<?php

namespace Tests\Feature\Chat;

use App\Models\ChatMessage;
use App\Models\ChatMessageAttachment;
use App\Models\Conversation;
use App\Models\ConversationParticipant;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Chat\MessagingService had zero direct test references despite being
 * 1,217 lines / 24 methods -- the largest zero-coverage service found by
 * the Phase 4 validation audit. ChatAuthorizationTest already covers
 * findOrCreateConversation()/getDirectory()'s role-matrix authorization;
 * this covers the message lifecycle, mute/archive/clear/delete, the
 * parental monitoring module, and the admin module -- all driven through
 * the real chat.* routes since the service builds its JsonResponse
 * directly (no controller layer left to test against separately).
 */
class MessagingServiceContractTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role, string $email): User
    {
        return User::factory()->create(['name' => ucfirst($role).' '.$email, 'email' => $email, 'role' => $role, 'password' => Hash::make('password')]);
    }

    private function makeDirectConversation(User $a, User $b): Conversation
    {
        $conv = Conversation::factory()->create(['type' => 'direct', 'created_by' => $a->id]);
        ConversationParticipant::factory()->create(['conversation_id' => $conv->id, 'user_id' => $a->id]);
        ConversationParticipant::factory()->create(['conversation_id' => $conv->id, 'user_id' => $b->id]);

        return $conv;
    }

    // ── Message lifecycle ───────────────────────────────────────────────

    public function test_a_participant_can_send_a_message_and_it_is_persisted(): void
    {
        $a = $this->makeUser('parent', 'a1@test.com');
        $b = $this->makeUser('student', 'b1@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $response = $this->actingAs($a)->postJson(route('chat.conversations.messages.send', $conv->id), [
            'body' => 'Hello there',
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conv->id,
            'sender_id' => $a->id,
            'body' => 'Hello there',
            'type' => 'text',
        ]);
        $this->assertSame($conv->fresh()->last_message_id, $response->json('id'));
    }

    public function test_a_participant_sees_the_other_person_typing(): void
    {
        $a = $this->makeUser('parent', 'a0@test.com');
        $b = $this->makeUser('student', 'b0@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $this->actingAs($b)->postJson(route('chat.conversations.typing', $conv->id))->assertOk();

        $this->actingAs($a)->getJson(route('chat.conversations.typing.get', $conv->id))
            ->assertOk()
            ->assertJson(['typing' => [$b->name]]);
    }

    public function test_a_non_participant_cannot_send_a_message(): void
    {
        $a = $this->makeUser('parent', 'a2@test.com');
        $b = $this->makeUser('student', 'b2@test.com');
        $conv = $this->makeDirectConversation($a, $b);
        $outsider = $this->makeUser('teacher', 'out2@test.com');

        $response = $this->actingAs($outsider)->postJson(route('chat.conversations.messages.send', $conv->id), [
            'body' => 'Should not land',
        ]);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('chat_messages', ['conversation_id' => $conv->id, 'body' => 'Should not land']);
    }

    public function test_get_messages_marks_the_other_participants_messages_as_read(): void
    {
        $a = $this->makeUser('parent', 'a3@test.com');
        $b = $this->makeUser('student', 'b3@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $msg = ChatMessage::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id' => $b->id,
            'body' => 'From B',
            'status' => 'sent',
        ]);

        $response = $this->actingAs($a)->getJson(route('chat.conversations.messages', $conv->id));

        $response->assertOk();
        $this->assertDatabaseHas('chat_message_reads', ['message_id' => $msg->id, 'user_id' => $a->id]);
        $this->assertSame('read', $msg->fresh()->status);

        $participant = ConversationParticipant::where('conversation_id', $conv->id)->where('user_id', $a->id)->first();
        $this->assertSame($msg->id, $participant->last_read_message_id);
    }

    public function test_get_older_messages_paginates_backwards_from_before_id(): void
    {
        $a = $this->makeUser('parent', 'a4@test.com');
        $b = $this->makeUser('student', 'b4@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $messages = collect(range(1, 5))->map(fn () => ChatMessage::factory()->create([
            'conversation_id' => $conv->id,
            'sender_id' => $b->id,
        ]));
        $oldestId = $messages->min('id');

        $response = $this->actingAs($a)->getJson(route('chat.conversations.messages.older', $conv->id).'?before_id='.$oldestId + 100);

        $response->assertOk();
        $this->assertCount(5, $response->json('messages'));
    }

    // ── Attachments ──────────────────────────────────────────────────────

    public function test_uploading_an_attachment_creates_a_message_and_stores_the_file(): void
    {
        Storage::fake('local');
        $a = $this->makeUser('parent', 'a5@test.com');
        $b = $this->makeUser('student', 'b5@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $response = $this->actingAs($a)->postJson(route('chat.conversations.attachments', $conv->id), [
            'file' => UploadedFile::fake()->image('proof.jpg'),
        ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('chat_messages', ['conversation_id' => $conv->id, 'type' => 'attachment']);
        $this->assertDatabaseHas('chat_message_attachments', ['original_name' => 'proof.jpg']);
    }

    public function test_a_non_participant_cannot_download_an_attachment(): void
    {
        Storage::fake('local');
        $a = $this->makeUser('parent', 'a6@test.com');
        $b = $this->makeUser('student', 'b6@test.com');
        $conv = $this->makeDirectConversation($a, $b);
        $outsider = $this->makeUser('teacher', 'out6@test.com');

        $this->actingAs($a)->postJson(route('chat.conversations.attachments', $conv->id), [
            'file' => UploadedFile::fake()->image('secret.jpg'),
        ]);
        $attachmentId = ChatMessageAttachment::first()->id;

        $response = $this->actingAs($outsider)->get(route('chat.attachment.download', $attachmentId));

        $response->assertStatus(403);
    }

    // ── Mute / Archive / Clear / Delete ─────────────────────────────────

    public function test_muting_a_conversation_sets_muted_at_for_the_current_participant_only(): void
    {
        $a = $this->makeUser('parent', 'a7@test.com');
        $b = $this->makeUser('student', 'b7@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $response = $this->actingAs($a)->patchJson(route('chat.conversations.mute', $conv->id));

        $response->assertOk();
        $this->assertNotNull(ConversationParticipant::where('conversation_id', $conv->id)->where('user_id', $a->id)->first()->muted_at);
        $this->assertNull(ConversationParticipant::where('conversation_id', $conv->id)->where('user_id', $b->id)->first()->muted_at);
    }

    /** @return list<int> the message ids $user is served for $conv */
    private function visibleMessageIds(User $user, Conversation $conv): array
    {
        return collect($this->actingAs($user)->getJson(route('chat.conversations.messages', $conv->id))
            ->assertOk()->json('messages'))->pluck('id')->all();
    }

    /** @return list<int> the conversation ids in $user's chat list */
    private function listedConversationIds(User $user): array
    {
        return collect($this->actingAs($user)->getJson(route('chat.contacts'))
            ->assertOk()->json())->pluck('conversation_id')->all();
    }

    public function test_clearing_a_chat_hides_it_for_me_only_and_deletes_nothing(): void
    {
        $a = $this->makeUser('parent', 'a8@test.com');
        $b = $this->makeUser('student', 'b8@test.com');
        $conv = $this->makeDirectConversation($a, $b);
        $old = ChatMessage::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $b->id]);

        $this->actingAs($a)->deleteJson(route('chat.conversations.clear', $conv->id))->assertOk();

        $this->assertNotNull(ChatMessage::find($old->id));       // nothing deleted
        $this->assertSame([], $this->visibleMessageIds($a, $conv));
        $this->assertSame([$old->id], $this->visibleMessageIds($b, $conv)); // the other person keeps it

        $new = ChatMessage::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $b->id]);
        $this->assertSame([$new->id], $this->visibleMessageIds($a, $conv));
    }

    public function test_deleting_a_chat_removes_it_from_my_list_until_a_new_message(): void
    {
        $a = $this->makeUser('parent', 'a9@test.com');
        $b = $this->makeUser('student', 'b9@test.com');
        $conv = $this->makeDirectConversation($a, $b);
        $old = ChatMessage::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $b->id]);
        $conv->update(['last_message_id' => $old->id]);

        $this->actingAs($a)->deleteJson(route('chat.conversations.delete', $conv->id))->assertOk();

        $this->assertDatabaseHas('conversations', ['id' => $conv->id, 'deleted_at' => null]);
        $this->assertNotNull(ChatMessage::find($old->id));
        $this->assertNotContains($conv->id, $this->listedConversationIds($a));
        $this->assertContains($conv->id, $this->listedConversationIds($b));

        $this->actingAs($b)->postJson(route('chat.conversations.messages.send', $conv->id), ['body' => 'Hello again'])
            ->assertStatus(201);
        $this->assertContains($conv->id, $this->listedConversationIds($a));
    }

    public function test_clear_all_chats_hides_my_chats_and_deletes_nothing(): void
    {
        $a = $this->makeUser('parent', 'a10@test.com');
        $b = $this->makeUser('student', 'b10@test.com');
        $myConv = $this->makeDirectConversation($a, $b);
        ChatMessage::factory()->create(['conversation_id' => $myConv->id, 'sender_id' => $b->id]);

        $this->actingAs($a)->deleteJson(route('chat.conversations.clear-all'))->assertOk();

        $this->assertDatabaseHas('conversations', ['id' => $myConv->id, 'deleted_at' => null]);
        $this->assertSame(1, ChatMessage::where('conversation_id', $myConv->id)->count());
        $this->assertNotContains($myConv->id, $this->listedConversationIds($a));
        $this->assertSame(1, count($this->visibleMessageIds($b, $myConv)));
    }

    public function test_admin_clear_all_no_longer_wipes_the_schools_chats(): void
    {
        $admin = $this->makeUser('admin', 'admin10@test.com');
        $c = $this->makeUser('parent', 'c11@test.com');
        $d = $this->makeUser('student', 'd11@test.com');
        $othersConv = $this->makeDirectConversation($c, $d);
        ChatMessage::factory()->create(['conversation_id' => $othersConv->id, 'sender_id' => $c->id]);

        $this->actingAs($admin)->deleteJson(route('chat.conversations.clear-all'))->assertOk();

        $this->assertDatabaseHas('conversations', ['id' => $othersConv->id, 'deleted_at' => null]);
        $this->assertSame(1, ChatMessage::where('conversation_id', $othersConv->id)->count());
    }

    public function test_admin_cannot_delete_a_chat_between_other_users(): void
    {
        $admin = $this->makeUser('admin', 'admin12@test.com');
        $c = $this->makeUser('parent', 'c12@test.com');
        $d = $this->makeUser('student', 'd12@test.com');
        $conv = $this->makeDirectConversation($c, $d);
        ChatMessage::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $c->id]);

        $this->actingAs($admin)->deleteJson(route('chat.conversations.delete', $conv->id))
            ->assertStatus(422)
            ->assertJsonPath('error', 'Chats between other users are kept for safety. Set the status to Closed instead.');

        $this->assertDatabaseHas('conversations', ['id' => $conv->id, 'deleted_at' => null]);
        $this->assertSame(1, ChatMessage::where('conversation_id', $conv->id)->count());
    }

    public function test_a_monitoring_parent_still_sees_messages_their_child_cleared(): void
    {
        $parent = $this->makeUser('parent', 'mon13@test.com');
        $childUser = $this->makeUser('student', 'child13@test.com');
        $student = Student::factory()->create(['user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'level' => 'SPM']);
        DB::table('parent_student')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id,
            'relationship' => 'Guardian', 'status' => 'active', 'is_primary' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $teacher = $this->makeUser('teacher', 't13@test.com');
        $conv = $this->makeDirectConversation($childUser, $teacher);
        $msg = ChatMessage::factory()->create(['conversation_id' => $conv->id, 'sender_id' => $teacher->id]);

        $this->actingAs($childUser)->deleteJson(route('chat.conversations.clear', $conv->id))->assertOk();

        $ids = collect($this->actingAs($parent)
            ->getJson(route('chat.monitor.child-conversation', [$student->id, $conv->id]))
            ->assertOk()->json('messages'))->pluck('id')->all();
        $this->assertSame([$msg->id], $ids);
    }

    // ── Parental monitoring ──────────────────────────────────────────────

    public function test_parent_can_list_monitored_children(): void
    {
        $parent = $this->makeUser('parent', 'mon1@test.com');
        $childUser = $this->makeUser('student', 'child1@test.com');
        $student = Student::factory()->create(['user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'level' => 'SPM']);
        DB::table('parent_student')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id,
            'relationship' => 'Guardian', 'status' => 'active', 'is_primary' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $response = $this->actingAs($parent)->getJson(route('chat.monitor.children'));

        $response->assertOk();
        $response->assertJsonFragment(['student_id' => $student->id]);
    }

    public function test_a_non_parent_cannot_access_the_monitoring_endpoint(): void
    {
        $student = $this->makeUser('student', 'nonparent1@test.com');

        $response = $this->actingAs($student)->getJson(route('chat.monitor.children'));

        $response->assertStatus(403);
    }

    public function test_parent_can_view_their_childs_conversation_list(): void
    {
        $parent = $this->makeUser('parent', 'mon2@test.com');
        $childUser = $this->makeUser('student', 'child2@test.com');
        $student = Student::factory()->create(['user_id' => $childUser->id, 'parent_user_id' => $parent->id, 'level' => 'SPM']);
        DB::table('parent_student')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id,
            'relationship' => 'Guardian', 'status' => 'active', 'is_primary' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $teacher = $this->makeUser('teacher', 'mon2teacher@test.com');
        $this->makeDirectConversation($childUser, $teacher);

        $response = $this->actingAs($parent)->getJson(route('chat.monitor.child-conversations', $student->id));

        $response->assertOk();
        $this->assertCount(1, $response->json());
    }

    public function test_parent_cannot_view_conversations_of_a_child_not_linked_to_them(): void
    {
        $parent = $this->makeUser('parent', 'mon3@test.com');
        $otherChildUser = $this->makeUser('student', 'child3@test.com');
        $unrelatedStudent = Student::create(['user_id' => $otherChildUser->id, 'level' => 'SPM']);

        $response = $this->actingAs($parent)->getJson(route('chat.monitor.child-conversations', $unrelatedStudent->id));

        $response->assertStatus(403);
    }

    // ── Admin module ──────────────────────────────────────────────────────

    public function test_admin_can_list_all_contacts(): void
    {
        $admin = $this->makeUser('admin', 'admin1@test.com');
        $a = $this->makeUser('parent', 'aAdmin1@test.com');
        $b = $this->makeUser('student', 'bAdmin1@test.com');
        $this->makeDirectConversation($a, $b);

        $response = $this->actingAs($admin)->getJson(route('chat.admin.contacts'));

        $response->assertOk();
        $this->assertNotEmpty($response->json());
    }

    public function test_a_non_admin_cannot_access_the_admin_contacts_endpoint(): void
    {
        $teacher = $this->makeUser('teacher', 'notadmin1@test.com');

        $response = $this->actingAs($teacher)->getJson(route('chat.admin.contacts'));

        $response->assertStatus(403);
    }

    public function test_admin_can_update_a_conversations_status(): void
    {
        $admin = $this->makeUser('admin', 'admin2@test.com');
        $a = $this->makeUser('parent', 'aAdmin2@test.com');
        $b = $this->makeUser('student', 'bAdmin2@test.com');
        $conv = $this->makeDirectConversation($a, $b);

        $response = $this->actingAs($admin)->patchJson(route('chat.admin.conversations.status', $conv->id), [
            'status' => 'resolved',
        ]);

        $response->assertOk();
        $this->assertSame('resolved', $conv->fresh()->status->value ?? $conv->fresh()->status);
    }
}
