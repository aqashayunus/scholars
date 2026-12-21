{{-- Phone heading of the message list (student, parent and teacher). Runs inside the chat widget's Alpine scope.
     The list is loaded again whenever it comes into view, so there is no refresh button. --}}
<div class="m-only m-chat-top" x-init="$watch('open', isOpen => isOpen && view === 'contacts' && loadContacts()); $watch('view', now => open && now === 'contacts' && loadContacts())">
    <div>
        <button type="button" class="m-back" @click="open = false"><x-mobile-icon name="back" /> Done</button>
        <button type="button" class="m-icon-btn" @click="promptClearAllChats()" x-show="contacts.length > 0" aria-label="Clear all chats"><x-mobile-icon name="trash" /></button>
        <button type="button" class="m-icon-btn" @click="openDirectoryView()" aria-label="New message"><x-mobile-icon name="compose" /></button>
    </div>
    <h2>Messages</h2>
</div>
