<?php
$messagePage = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
if (!in_array($messagePage, ['admin.php', 'assistant.php', 'customer.php'], true)) {
    $messagePage = 'customer.php';
}
?>
<section class="messenger-shell" aria-label="Messages">
    <aside class="messenger-sidebar">
        <header class="messenger-sidebar-header">
            <div class="messenger-sidebar-title">
                <h2>Chats</h2>
                <p>Your conversations</p>
            </div>
            <label class="messenger-search">
                <i class="fas fa-search" aria-hidden="true"></i>
                <span class="sr-only">Search conversations</span>
                <input type="search" placeholder="Search conversations" data-messenger-search autocomplete="off">
            </label>
            <label class="messenger-recipient-picker">
                <span>Select recipient</span>
                <select data-messenger-recipient <?= $messageContacts === [] ? 'disabled' : '' ?>>
                    <option value="" disabled <?= $activeMessageContact === null ? 'selected' : '' ?>>Choose a recipient...</option>
                    <?php foreach ($messageContacts as $recipient):
                        $recipientId = (int) $recipient['id'];
                        $recipientUrl = $messagePage . '?page=messages&with=' . $recipientId;
                        $isSelectedRecipient = $activeMessageContact !== null
                            && (int) $activeMessageContact['id'] === $recipientId;
                    ?>
                    <option value="<?= htmlspecialchars($recipientUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" <?= $isSelectedRecipient ? 'selected' : '' ?>>
                        <?= htmlspecialchars((string) $recipient['fullname'] . ' (' . ucfirst((string) $recipient['role']) . ')', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="messenger-filter-tabs" role="group" aria-label="Filter conversations">
                <button type="button" class="is-active" data-messenger-filter="all" aria-pressed="true">All</button>
                <button type="button" data-messenger-filter="unread" aria-pressed="false">Unread</button>
                <button type="button" data-messenger-filter="read" aria-pressed="false">Read</button>
            </div>
        </header>
        <nav class="messenger-contact-list" aria-label="Conversations">
            <?php foreach ($messageContacts as $contact):
                $contactId = (int) $contact['id'];
                $contactName = (string) $contact['fullname'];
                $nameParts = preg_split('/\s+/', trim($contactName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
                $avatar = '';
                foreach (array_slice($nameParts, 0, 2) as $namePart) {
                    $avatar .= strtoupper(substr($namePart, 0, 1));
                }
                $isActiveContact = $activeMessageContact !== null
                    && (int) $activeMessageContact['id'] === $contactId;
                $contactUrl = $messagePage . '?page=messages&with=' . $contactId;
            ?>
            <a class="messenger-contact<?= $isActiveContact ? ' is-active' : '' ?>"
               data-contact-name="<?= htmlspecialchars(mb_strtolower($contactName), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
               data-unread="<?= (int) $contact['unread_count'] > 0 ? 'true' : 'false' ?>"
               href="<?= htmlspecialchars($contactUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>"
               <?= $isActiveContact ? 'aria-current="page"' : '' ?>>
                <span class="messenger-avatar" aria-hidden="true"><?= htmlspecialchars($avatar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
                <span class="messenger-contact-copy">
                    <strong><?= htmlspecialchars($contactName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong>
                    <small><?= htmlspecialchars(ucfirst((string) $contact['role']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small>
                </span>
                <?php if ((int) $contact['unread_count'] > 0): ?>
                <span class="messenger-unread-count"><?= (int) $contact['unread_count'] ?></span>
                <?php endif; ?>
            </a>
            <?php endforeach; ?>
            <?php if ($messageContacts === []): ?>
            <p class="messenger-empty-contacts">No active contacts yet.</p>
            <?php else: ?>
            <p class="messenger-empty-contacts" data-messenger-no-results hidden>No conversations match your filters.</p>
            <?php endif; ?>
        </nav>
    </aside>

    <section class="messenger-conversation" aria-label="Conversation">
        <?php if ($activeMessageContact !== null):
            $activeContactName = (string) $activeMessageContact['fullname'];
            $activeNameParts = preg_split('/\s+/', trim($activeContactName), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $activeAvatar = '';
            foreach (array_slice($activeNameParts, 0, 2) as $namePart) {
                $activeAvatar .= strtoupper(substr($namePart, 0, 1));
            }
        ?>
        <header class="messenger-conversation-header">
            <span class="messenger-avatar" aria-hidden="true"><?= htmlspecialchars($activeAvatar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></span>
            <div>
                <h2><?= htmlspecialchars($activeContactName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h2>
                <p><?= htmlspecialchars(ucfirst((string) $activeMessageContact['role']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
            </div>
        </header>
        <div class="messenger-thread" role="log" aria-live="polite" aria-relevant="additions text">
            <?php if ($conversationMessages === []): ?>
            <div class="messenger-empty-thread">
                <span class="messenger-empty-icon" aria-hidden="true">✉</span>
                <h3>Start the conversation</h3>
                <p>Send <?= htmlspecialchars($activeContactName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> a message to get things started.</p>
            </div>
            <?php else: ?>
                <?php foreach ($conversationMessages as $message):
                    $isOwnMessage = (int) $message['sender_id'] === (int) $user_id;
                ?>
                <div class="messenger-message<?= $isOwnMessage ? ' is-own' : '' ?>">
                    <div class="messenger-bubble">
                        <p><?= nl2br(htmlspecialchars((string) $message['message'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) ?></p>
                        <time datetime="<?= htmlspecialchars((string) $message['created_at'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>">
                            <?= date('g:i A', strtotime((string) $message['created_at'])) ?>
                        </time>
                    </div>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <form class="messenger-compose" method="POST">
            <?= csrfField() ?>
            <input type="hidden" name="receiver_id" value="<?= (int) $activeMessageContact['id'] ?>">
            <label class="sr-only" for="messageInput">Write a message</label>
            <textarea id="messageInput" name="message" rows="1" maxlength="4000" placeholder="Write a message..." required></textarea>
            <button type="submit" name="send_message" class="messenger-send" aria-label="Send message">
                <span aria-hidden="true">➤</span>
            </button>
        </form>
        <?php else: ?>
        <div class="messenger-no-conversation">
            <span class="messenger-empty-icon" aria-hidden="true">✉</span>
            <h2>Your conversations</h2>
            <p>Choose someone from your contacts to start chatting.</p>
        </div>
        <?php endif; ?>
    </section>
</section>
