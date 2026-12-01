{{--
    The Creator assistant (Copilot): parked here and shown as a page of the Creator's side panel, opened by the sparkle
    in the panel's tab strip (surveyjs.addCopilotPage, pages/assistant.js); the panel's own header names it, and it's
    drawn in the Creator's look (its spg-input box, svc-btn buttons and variables). A bar with "Review changes" (each
    proposal held for Apply or Discard instead of applied at once) and a new conversation, the conversation, then a box
    for the next instruction with an image to attach. Every change undoes in one step.
--}}
<div hidden data-assistant-park>
    <div id="formAssistant" class="pc-assistant">
        <div class="pc-assistant-bar">
            <label title="{{ __('Hold each change for you to apply or discard') }}">
                <input type="checkbox" data-assistant-review> {{ __('Review changes') }}
            </label>
            <button type="button" class="pc-assistant-icon ms-auto" data-assistant-clear aria-label="{{ __('New conversation') }}" title="{{ __('New conversation') }}">
                <i class="fa-regular fa-rotate-left" aria-hidden="true"></i>
            </button>
        </div>

        <div class="pc-assistant-thread" data-assistant-thread role="log" aria-live="polite">
            <div class="pc-assistant-empty" data-assistant-empty>
                <i class="fa-duotone fa-sparkles" aria-hidden="true"></i>
                <strong>{{ __('Describe the form you want') }}</strong>
                <p class="pc-assistant-muted">{{ __('Copilot adds, changes and arranges questions, links them to your zones and styles the form. Every change can be undone.') }}</p>
            </div>
        </div>

        <form class="pc-assistant-compose" data-assistant-form novalidate>
            <div class="pc-assistant-attachments" data-assistant-attachments hidden></div>
            {{-- one bar: attach at the start, the box growing with what's typed (Enter sends, Shift+Enter adds a line), send at the end --}}
            <div class="pc-assistant-field">
                <input type="file" accept="image/png,image/jpeg,image/gif,image/webp" hidden data-assistant-file>
                {{-- + opens a menu of what can be added to the message; an image is the only thing so far --}}
                <div class="pc-assistant-add">
                    <button type="button" class="pc-assistant-icon" data-assistant-add aria-label="{{ __('Add') }}" title="{{ __('Add') }}"
                        aria-haspopup="menu" aria-expanded="false" aria-controls="assistantAddMenu">
                        <i class="fa-regular fa-plus" aria-hidden="true"></i>
                    </button>
                    <div id="assistantAddMenu" class="pc-assistant-menu" role="menu" hidden data-assistant-menu>
                        <button type="button" class="pc-assistant-menu-item" role="menuitem" data-assistant-attach>
                            <i class="fa-regular fa-paperclip" aria-hidden="true"></i><span>{{ __('Add an image') }}</span>
                        </button>
                    </div>
                </div>
                <label class="sr-only" for="assistantInput">{{ __('Instruction') }}</label>
                <textarea id="assistantInput" class="pc-assistant-input" rows="1" maxlength="4000" data-assistant-input
                    placeholder="{{ __('Ask Copilot to build or change the form') }}"></textarea>
                <button type="submit" class="pc-assistant-icon pc-assistant-send" data-assistant-send aria-label="{{ __('Send') }}" title="{{ __('Send (Enter)') }}">
                    <i class="fa-regular fa-paper-plane-top" aria-hidden="true"></i>
                </button>
            </div>
        </form>
    </div>
</div>
