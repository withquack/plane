<?php

namespace QuackHost\Livery;

use Filament\Forms\View\FormsIconAlias;
use Filament\Notifications\View\NotificationsIconAlias;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\View\SupportIconAlias;
use Filament\Tables\View\TablesIconAlias;
use Illuminate\Support\HtmlString;

/**
 * QuackPlane's icons, each our own, as design.md has them under Pictures (land's src/icons): drawn square by square with
 * hard edges, the arrows on a grid of 20 and the others on 16, each square 2 across. One is drawn at its grid's own size
 * in the middle of the box asked for, so its squares stay whole, and .lv-pixels (screens.css) keeps them so on a display
 * scaled to 125%. It takes the color of the words around it and is hidden from a screen reader, so a button with nothing
 * else in it has a label.
 *
 * In a view: {{ \QuackHost\Livery\Icon::of('chevron-down') }}.
 */
final class Icon
{
    private const DRAWN = [
        'arrow' => [20, 'M1 9h18v2H1zM15 7h2v2h-2zM13 5h2v2h-2zM11 3h2v2h-2zM15 11h2v2h-2zM13 13h2v2h-2zM11 15h2v2h-2z'],
        'arrow-left' => [20, 'M1 9h18v2H1zM3 7h2v2h-2zM5 5h2v2h-2zM7 3h2v2h-2zM3 11h2v2h-2zM5 13h2v2h-2zM7 15h2v2h-2z'],
        'chevron-down' => [16, 'M3 5h2v2h-2zM11 5h2v2h-2zM5 7h2v2h-2zM9 7h2v2h-2zM7 9h2v2h-2z'],
        'chevron-up' => [16, 'M7 5h2v2h-2zM5 7h2v2h-2zM9 7h2v2h-2zM3 9h2v2h-2zM11 9h2v2h-2z'],
        'close' => [16, 'M3 3h2v2h-2zM11 3h2v2h-2zM5 5h2v2h-2zM9 5h2v2h-2zM7 7h2v2h-2zM5 9h2v2h-2zM9 9h2v2h-2zM3 11h2v2h-2zM11 11h2v2h-2z'],
        // Two sheets, one over the other.
        'copy' => [16, 'M1 1h10v2h-10zM1 3h2v8h-2zM9 3h2v2h-2zM3 9h2v2h-2zM5 5h10v2h-10zM5 7h2v6h-2zM13 7h2v6h-2zM5 13h10v2h-10z'],
        'zoom-out' => [16, 'M3 1h8v2h-8zM1 3h2v2h-2zM11 3h2v2h-2zM1 5h2v2h-2zM5 5h4v2h-4zM11 5h2v2h-2zM1 7h2v2h-2zM11 7h2v2h-2zM3 9h8v2h-8zM11 11h2v2h-2zM13 13h2v2h-2z'],
    ];

    /** @param int $size the side of its box in pixels, its grid's own at least */
    public static function of(string $name, int $size = 20, string $class = ''): HtmlString
    {
        [$grid, $squares] = self::DRAWN[$name];
        $size = max($size, $grid);
        $from = ($grid - $size) / 2;
        $class = rtrim("lv-pixels $class");

        return new HtmlString("<svg class=\"$class\" viewBox=\"$from $from $size $size\" width=\"$size\" height=\"$size\" fill=\"currentColor\" shape-rendering=\"crispEdges\" aria-hidden=\"true\"><path d=\"$squares\"/></svg>");
    }

    /** In the place of the icon sets' own in what Filament draws itself: its lists, sections, fields, questions and notices. */
    public static function boot(): void
    {
        FilamentIcon::register([
            FormsIconAlias::COMPONENTS_TEXT_INPUT_ACTIONS_COPY => self::of('copy'),
            NotificationsIconAlias::NOTIFICATION_CLOSE_BUTTON => self::of('close'),
            SupportIconAlias::BADGE_DELETE_BUTTON => self::of('close', 16),
            SupportIconAlias::MODAL_CLOSE_BUTTON => self::of('close'),
            SupportIconAlias::PAGINATION_NEXT_BUTTON => self::of('arrow'),
            SupportIconAlias::PAGINATION_PREVIOUS_BUTTON => self::of('arrow-left'),
            // Turned upside down by Filament while the section is closed.
            SupportIconAlias::SECTION_COLLAPSE_BUTTON => self::of('chevron-up'),
            TablesIconAlias::HEADER_CELL_SORT_BUTTON => self::of('chevron-down'),
            TablesIconAlias::HEADER_CELL_SORT_ASC_BUTTON => self::of('chevron-up'),
            TablesIconAlias::HEADER_CELL_SORT_DESC_BUTTON => self::of('chevron-down'),
        ]);
    }
}
