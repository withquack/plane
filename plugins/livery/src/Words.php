<?php

namespace QuackHost\Livery;

use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

/**
 * Buttons say what they do, and stand where the drawing puts them. Pelican draws a table's toolbar buttons as colored
 * pictures whose words show only when pointed at, on the left of the box; here they are those words, at the far end
 * of the box's head, the way the drawing has "Backups … Back up now", the list's main one orange. The head's near end
 * says what the list is, and how many it holds; its search stands before the buttons (see livery.css). What acts on
 * chosen rows stays under the head, where the choosing is.
 */
final class Words
{
    /**
     * Each component of an action's form, however deep, given to $each: the form is made with the table, before
     * livery's changes to the table run, so a field in it is changed where it stands.
     */
    public static function fields(Action $action, Closure $each): void
    {
        $walk = function (array $components) use (&$walk, $each) {
            foreach ($components as $component) {
                $each($component);

                // A group of buttons in a form keeps them as its children, so they are reached the same way.
                if (is_object($component) && method_exists($component, 'getDefaultChildComponents') && is_array($children = $component->getDefaultChildComponents())) {
                    $walk($children);
                }
            }
        };

        if (is_array($form = (fn () => $this->schema)->call($action))) {
            $walk($form);
        }
    }

    /**
     * The buttons over a list, in the toolbar or the head, in words; and the list's own two, for filtering it and for
     * choosing its columns, which Filament draws as a funnel and a grid with a count on the funnel, as "Filter" and
     * "Columns".
     *
     * @param array<string, string> $words a button's words by its name, where Pelican's own say more than they need
     */
    public static function toolbar(Table $table, array $words = []): Table
    {
        foreach ([...$table->getToolbarActions(), ...$table->getHeaderActions()] as $action) {
            if (!$action instanceof Action) {
                continue;
            }

            $label = $words[$action->getName()] ?? ($action->isLabelHidden() ? ($action->getTooltip() ?? $action->getLabel()) : null);

            if (filled($label)) {
                $action->label($label)->hiddenLabel(false)->tooltip(null)->icon(null)->color('gray')->button();
            }
        }

        return $table
            ->filtersTriggerAction(fn (Action $action) => $action->label('Filter')->hiddenLabel(false)->tooltip(null)->icon(null)->badge(null)->color('gray')->button())
            ->columnManagerTriggerAction(fn (Action $action) => $action->label('Columns')->hiddenLabel(false)->tooltip(null)->icon(null)->color('gray')->button());
    }

    /**
     * A row's actions: the one that shows the row (by name, "view" unless said otherwise) is the row itself, opened by
     * a click anywhere on it, so it has no button; the rest are words, gray, where Pelican draws an eye, a pencil and a
     * bin.
     *
     * @param array<string, string> $words
     */
    public static function rows(Table $table, ?string $open = 'view', array $words = []): Table
    {
        foreach ($table->getRecordActions() as $action) {
            if (!$action instanceof Action) {
                continue;
            }

            if ($open !== null && $action->getName() === $open) {
                $action->extraAttributes(['class' => 'lv-by-row'], merge: true);

                continue;
            }

            $action->label($words[$action->getName()] ?? $action->getLabel())->hiddenLabel(false)->icon(null)->link()->color('gray');
        }

        return $open !== null ? $table->recordAction($open) : $table;
    }

    /**
     * The table's buttons, in words, moved to the far end of its head, whose near end is its title and, given one,
     * a count ("2 of 10") or any other few words, in small gray print. The list's main button, the first unless
     * another is named (or none, given false), is orange and last, at the box's edge; the rest are words that take a
     * fill when pointed at. Given $about, a sentence or two under the row says what the list's things are, for a list
     * whose name alone does not (the admin side's backup hosts, eggs, mounts).
     *
     * @param array<string, string> $words
     */
    public static function head(Table $table, string|Closure|HtmlString $title, string|Closure|null $count = null, array $words = [], string|false|null $main = null, ?string $about = null): Table
    {
        if (filled($about)) {
            $table->description($about);
        }

        self::toolbar($table, $words);

        $buttons = [];
        $rest = [];
        foreach ($table->getToolbarActions() as $action) {
            if ($action instanceof Action && !$action instanceof BulkAction) {
                $main ??= $action->getName();
                $buttons[] = $action->color($action->getName() === $main ? 'primary' : 'gray');
            } else {
                $rest[] = $action;
            }
        }

        // The main button last, flush with the box's edge.
        usort($buttons, fn (Action $a, Action $b) => ($a->getName() === $main) <=> ($b->getName() === $main));

        return $table
            ->toolbarActions($rest)
            ->headerActions([...$table->getHeaderActions(), ...$buttons])
            ->heading(fn () => new HtmlString(view('livery::table-head', [
                'title' => value($title),
                'count' => value($count),
            ])->render()));
    }

    /**
     * A page's own buttons, at the top right of its head, in words where Pelican draws pictures: a floppy disk for
     * Save, a bin for Delete, arrows for Export. Its main button (Save) stays orange; Delete is gray words that turn red
     * when pointed at, as a row's Delete does, so the one irreversible button is not the loudest; the rest are gray.
     * Called as each page is drawn (LiveryProvider), on every panel.
     */
    public static function page(object $component): void
    {
        if (!method_exists($component, 'getCachedHeaderActions')) {
            return;
        }

        foreach ($component->getCachedHeaderActions() as $action) {
            if (!$action instanceof Action || !($action->isIconButton() || $action->isLabelHidden())) {
                continue;
            }

            $label = $action->getTooltip() ?? $action->getLabel();
            if (blank($label)) {
                continue;
            }

            $danger = $action->getColor() === 'danger';
            $main = in_array($action->getName(), ['save', 'create'], true);
            $action->label($label)->hiddenLabel(false)->tooltip(null)->icon(null)->button()
                ->color($main && !$danger ? 'primary' : 'gray');

            if ($danger) {
                $action->extraAttributes(['class' => 'lv-danger'], merge: true);
            }
        }
    }
}
