<?php

declare(strict_types=1);

namespace Onelegstudios\Refit\Libraries\Sheaf;

use Onelegstudios\Refit\Icons\IconMap;
use Onelegstudios\Refit\Plan\Actions\ShapeBadgePills;
use Onelegstudios\Refit\Plan\Actions\SizeOutlineButtonIcons;
use Onelegstudios\Refit\Plan\Actions\WrapControlsInFields;

/**
 * Curated translations from Flux's components to Sheaf's.
 *
 * Semantic rather than mechanical, the same way {@see IconMap} is: Flux's
 * `callout` is Sheaf's `alerts`, and Flux's `menu.*` is Sheaf's `dropdown.*`.
 * The table covers every `<flux:*>` tag the five starter kit variants write, and
 * anything outside it is reported rather than guessed at.
 *
 * Names are checked against `resources/sheaf/components.json`, which
 * `composer sheaf:run` records from Sheaf's own registry, so a component renamed
 * upstream fails CI rather than a user's view.
 *
 * @see /docs/development/internals/component-mapping#componentmap
 */
final class ComponentMap
{
    /** Everything Sheaf's CLI installs answers to this. */
    public const string PREFIX = 'x-ui.';

    /**
     * Flux tag mapped to its Sheaf equivalent.
     *
     * @var array<string, string>
     */
    public const array TAGS = [
        // Text and layout primitives.
        'flux:button' => 'x-ui.button',
        'flux:heading' => 'x-ui.heading',
        // Sheaf has no `subheading`, so both land here and MuteSecondaryText
        // restates the contrast Sheaf's `text` does not keep. Its `description`
        // is a form element rather than a text style.
        'flux:subheading' => 'x-ui.text',
        'flux:text' => 'x-ui.text',
        'flux:link' => 'x-ui.link',
        'flux:badge' => 'x-ui.badge',
        'flux:separator' => 'x-ui.separator',
        'flux:avatar' => 'x-ui.avatar',
        'flux:tooltip' => 'x-ui.tooltip',
        // Flux's longhand, which RestructureOverlays has already rewritten the
        // shorthand `content` attribute into.
        'flux:tooltip.content' => 'x-ui.tooltip.content',
        // Sheaf files a callout under the plural. Both parts are the longhand
        // RestructureCallouts has already written out, Sheaf's alert taking
        // neither as a prop.
        'flux:callout' => 'x-ui.alerts',
        'flux:callout.heading' => 'x-ui.alerts.heading',
        'flux:callout.text' => 'x-ui.alerts.description',

        // Form controls.
        'flux:input' => 'x-ui.input',
        // Nothing the kit ships writes one, Flux's own inputs drawing their
        // own. This is for the markup refit adds beside a bare `<input>`.
        'flux:error' => 'x-ui.error',
        'flux:checkbox' => 'x-ui.checkbox',
        // Sheaf ships no bare `radio`: an option is always `radio.item` inside
        // a `radio.group`, which is what the kit writes anyway.
        'flux:radio' => 'x-ui.radio.item',
        'flux:radio.group' => 'x-ui.radio.group',
        'flux:select' => 'x-ui.select',
        'flux:select.option' => 'x-ui.select.option',
        'flux:otp' => 'x-ui.otp',

        // Icons. The dotted form becomes an attribute rather than a tag name and
        // is handled separately; Flux's own spinner maps like any other tag.
        'flux:icon' => 'x-ui.icon',
        'flux:icon.loading' => 'x-ui.icon.loading',

        // Overlays.
        'flux:modal' => 'x-ui.modal',
        'flux:modal.trigger' => 'x-ui.modal.trigger',
        'flux:dropdown' => 'x-ui.dropdown',
        // Sheaf takes a dropdown's contents as a named slot, and
        // RestructureOverlays has already lifted the trigger out.
        'flux:menu' => 'x-slot:menu',
        'flux:menu.item' => 'x-ui.dropdown.item',
        'flux:menu.separator' => 'x-ui.dropdown.separator',
        'flux:menu.heading' => 'x-ui.dropdown.group',
        'flux:menu.radio.group' => 'x-ui.dropdown.group',

        // Chrome. These appear only in the layout files, which refit replaces
        // wholesale — but a project that moved one elsewhere still gets a
        // sensible rewrite rather than a warning.
        'flux:sidebar' => 'x-ui.sidebar',
        'flux:sidebar.toggle' => 'x-ui.sidebar.toggle',
        'flux:sidebar.nav' => 'x-ui.navlist',
        'flux:sidebar.item' => 'x-ui.navlist.item',
        'flux:sidebar.group' => 'x-ui.navlist.group',
        'flux:sidebar.brand' => 'x-ui.brand',
        'flux:navlist' => 'x-ui.navlist',
        'flux:navlist.item' => 'x-ui.navlist.item',
        'flux:navlist.group' => 'x-ui.navlist.group',
        'flux:navbar' => 'x-ui.navbar',
        'flux:navbar.item' => 'x-ui.navbar.item',
        'flux:brand' => 'x-ui.brand',
        'flux:header' => 'x-ui.layout.header',
        'flux:main' => 'x-ui.layout.main',
        'flux:toast' => 'x-ui.toast',
        // Flux's toast.group is the container, which Sheaf's bare `toast` is.
        'flux:toast.group' => 'x-ui.toast',
    ];

    /**
     * Flux tags with no Sheaf counterpart, and what to say about each.
     *
     * An explicit table rather than the unknown-tag path, so the report can
     * explain the gap instead of only naming it. All of these are chrome, which
     * refit rewrites from stubs, so an ordinary run produces none of these
     * warnings.
     *
     * @var array<string, string>
     */
    public const array UNMAPPED = [
        'flux:profile' => 'Sheaf ships no profile component — the sidebar footer is ordinary markup.',
        'flux:sidebar.profile' => 'Sheaf ships no profile component — the sidebar footer is ordinary markup.',
        'flux:sidebar.header' => 'Sheaf\'s sidebar takes its header through <x-slot:brand> rather than a tag.',
        'flux:sidebar.collapse' => 'Sheaf collapses the sidebar from <x-ui.sidebar.toggle> instead.',
        'flux:spacer' => 'Inside a sidebar this is <x-ui.sidebar.push>; elsewhere it has no counterpart.',
    ];

    /**
     * Sheaf components refit writes itself, that no Flux tag maps to.
     *
     * The three parts of the wrapper {@see WrapControlsInFields} puts around a
     * control Sheaf will neither label nor error. Nothing in TAGS asks for them,
     * so the install list names them here.
     *
     * @var list<string>
     */
    public const array SUPPORTING = ['error', 'field', 'label'];

    /**
     * Attributes Sheaf spells differently, keyed by the Flux name.
     *
     * Matched by name alone, across every Sheaf tag, because a prop belongs to
     * the one component that declares it and no two here collide.
     *
     * @var array<string, string>
     */
    public const array ATTRIBUTES = [
        'icon-trailing' => 'iconAfter',
        'icon:trailing' => 'iconAfter',
        'icon-leading' => 'icon',
        'icon:leading' => 'icon',
        // The eye on a password field. Both libraries draw it, but `viewable` is
        // not a Sheaf prop — left alone it lands on the wrapper div and every
        // password in the kit loses its reveal button.
        'viewable' => 'revealable',
    ];

    /**
     * Flux attributes Sheaf has no use for, removed rather than renamed.
     *
     * `icon:variant` is the pass-through weight for a component's icon. The tags
     * that declare an `iconVariant` get it renamed through
     * {@see TAG_ATTRIBUTES}; anywhere else nothing reads it, and left in place
     * it renders as a literal attribute. Matched bound or not.
     *
     * @var list<string>
     */
    public const array DROPPED = ['icon:variant'];

    /**
     * Sheaf tags that hand every `icon:*` attribute on to their icon.
     *
     * On these `icon:variant` is read — it becomes the icon's `variant` — so
     * {@see DROPPED} leaves it where it is.
     *
     * @var list<string>
     */
    public const array FORWARDS_ICON_ATTRIBUTES = ['x-ui.navbar.item', 'x-ui.navlist.item'];

    /**
     * Attributes that only one component renames, keyed by the Sheaf tag.
     *
     * ATTRIBUTES cannot carry these, because it matches on the attribute name
     * alone and `name` is the one word both libraries spend everywhere: the icon
     * on `<x-ui.icon>`, the field on `<x-ui.input>`, the bag key on
     * `<x-ui.error>`.
     *
     * A modal is the one place it means identity. Flux calls a modal and its
     * trigger by `name`; Sheaf pairs them on `id` and reads nothing from `name`,
     * so both halves render, neither is wired to the other, and the button is
     * dead. The kit's "Enable 2FA" and "Delete account" both land here.
     *
     * Keyed by the Sheaf name because this table is read after the tag rename.
     *
     * @var array<string, array<string, string>>
     */
    public const array TAG_ATTRIBUTES = [
        // `focusable` is the same story in miniature. Sheaf defaults it on, so
        // this changes no behaviour; it stops the prop landing on the wrapper
        // div as a stray HTML attribute.
        'x-ui.modal' => ['name' => 'id', 'focusable' => 'autofocus'],
        'x-ui.modal.trigger' => ['name' => 'id'],
        // Where the bubble goes. Both take the same four words and only the prop
        // differs, so left alone every tooltip in a header points up.
        'x-ui.tooltip' => ['position' => 'placement'],
        // The word above a group of nav items. Sheaf reads nothing from
        // `heading`, so left alone the sidebar's "Platform" never renders.
        'x-ui.navlist.group' => ['heading' => 'label'],
        // Which nav item is the one you are on. Sheaf reads nothing from
        // `current` and falls back to URL equality, which is why this is easy to
        // miss: on an exact-match route it lands on the same answer. The
        // settings sidebar's `routeIs('teams.*')` is where the two disagree.
        'x-ui.navlist.item' => ['current' => 'active'],
        'x-ui.navbar.item' => ['current' => 'active'],
        // How round a badge is. Sheaf spends `rounded` nowhere, so left alone it
        // lands on the wrapper as a stray HTML attribute. Tag-keyed rather than
        // global because `rounded` is an ordinary word to want back later.
        // {@see ShapeBadgePills} writes Flux's older `variant="pill"` into this
        // spelling first.
        'x-ui.badge' => ['rounded' => 'pill', 'icon:variant' => 'iconVariant'],
        // The weight of the component's own icon. These three declare it as a
        // prop and read nothing from Flux's `icon:variant`. Sheaf draws an
        // outline icon a step larger, which {@see SizeOutlineButtonIcons} fixes.
        'x-ui.button' => ['icon:variant' => 'iconVariant'],
        'x-ui.dropdown.item' => ['icon:variant' => 'iconVariant'],
    ];

    /**
     * Attribute values Sheaf spells differently, keyed by tag then attribute.
     *
     * Flux's `filled` is Sheaf's `solid` — the same 5% neutral wash, class for
     * class — and Flux's `subtle` is Sheaf's `ghost`. Sheaf's `soft` reads like
     * the match and is not one.
     *
     * Only the variants the kit actually writes are listed. An unrecognised
     * value is left alone, because Sheaf passes unknown variants through to
     * classes rather than throwing.
     *
     * `primary` is left alone deliberately: the word means the same thing in
     * both libraries. Translating it to `solid` reads as a synonym and is not
     * one — Sheaf's `solid` is the quiet secondary of the set.
     *
     * A heading's `level` is listed in full for the opposite reason: Sheaf does
     * not pass an unrecognised level through, it discards it. A heading's `size`
     * looks like the same exception and is not one — `base` is there because
     * refit writes it into the tree first.
     *
     * The value keys are `array-key` rather than `string` because of the level
     * column: PHP folds a numeric string key down to an int, so `'1'` is stored
     * as `1`. {@see value()} coerces the same way.
     *
     * @var array<string, array<string, array<array-key, string>>>
     */
    public const array VALUES = [
        'flux:button' => [
            'variant' => [
                'filled' => 'solid',
                'subtle' => 'ghost',
                'danger' => 'danger',
            ],
        ],
        // Flux numbers a heading's level; Sheaf names them, and falls back to
        // `h2` for anything that is not `h1` through `h6`. Nothing on the
        // rendered page shows the difference, `h2` being plausible there.
        //
        // The size column is the two libraries spelling the same words at
        // different points on the scale: Flux has three outcomes and Sheaf has
        // eight, so `lg` is `text-base` there and `text-xl` here. `xl` lands on
        // the same step in both and is listed to record that it was checked.
        //
        // `base` is Flux's own prop default, which the kit never writes out. An
        // `AddAttribute` ahead of the rename puts it in the file, so this column
        // translates it like any other written value.
        'flux:heading' => [
            'level' => [
                '1' => 'h1',
                '2' => 'h2',
                '3' => 'h3',
                '4' => 'h4',
                '5' => 'h5',
                '6' => 'h6',
            ],
            'size' => [
                'base' => 'xs',
                'lg' => 'sm',
                'xl' => 'xl',
            ],
        ],
        // A badge's interesting half is the value neither library writes. Flux
        // leaves `variant` null and draws a tinted chip; Sheaf defaults to
        // `solid` and paints white on near-black, so an `AddAttribute` after the
        // rename writes Sheaf's `outline` onto every badge that named none.
        //
        // So `solid` is the only entry, and the pass over it is what stops the
        // tint being added on top. Flux's `pill` is not a colour at all, and
        // {@see ShapeBadgePills} unwrites it before this table is asked.
        'flux:badge' => [
            'variant' => [
                'solid' => 'solid',
            ],
        ],
        // Sheaf names the red one after the state rather than the consequence,
        // and falls back to blue for a word it does not know — so the kit's
        // `danger` callouts come out as calm blue notices.
        'flux:callout' => [
            'variant' => [
                'danger' => 'error',
            ],
        ],
    ];

    /**
     * Values refit can only translate when they are written out, and what to say
     * when a project has bound them instead.
     *
     * VALUES reads literals, and a bound attribute carries a PHP expression. For
     * a variant that is the right answer either way: Sheaf sends a word it does
     * not know through to classes, so an untranslated variant looks wrong on the
     * page rather than going missing.
     *
     * A heading's level is the one place that reasoning fails, because the
     * fallback there is silent. An ordinary run produces none of these warnings,
     * since the kit writes its levels out.
     *
     * Curated for the same reason {@see UNMAPPED} is: a warning that only names
     * the gap leaves the reader to work out why it matters.
     *
     * @var array<string, array<string, string>>
     */
    public const array BOUND_VALUES = [
        'flux:heading' => [
            'level' => 'Sheaf names heading levels rather than numbering them, and quietly renders an <h2> for anything that is not h1 through h6.',
        ],
    ];

    public static function tag(string $flux): ?string
    {
        return self::TAGS[$flux] ?? null;
    }

    /**
     * Whether a Sheaf tag wants a Flux attribute gone, bound or not.
     */
    public static function dropped(string $tag, string $flux): bool
    {
        $bare = ltrim($flux, ':');

        if (in_array($tag, self::FORWARDS_ICON_ATTRIBUTES, true) || self::tagAttribute($tag, $bare) !== null) {
            return false;
        }

        return in_array($bare, self::DROPPED, true);
    }

    public static function attribute(string $flux): ?string
    {
        return self::ATTRIBUTES[$flux] ?? null;
    }

    /**
     * The rename a single Sheaf tag asks for, or null when it asks for none.
     */
    public static function tagAttribute(string $tag, string $flux): ?string
    {
        return self::TAG_ATTRIBUTES[$tag][$flux] ?? null;
    }

    public static function value(string $tag, string $attribute, string $value): ?string
    {
        return self::VALUES[$tag][$attribute][$value] ?? null;
    }

    /**
     * The reason a Flux tag has no Sheaf equivalent, when refit knows one.
     */
    public static function whyUnmapped(string $flux): ?string
    {
        return self::UNMAPPED[$flux] ?? null;
    }

    /**
     * Why a bound value on a Flux tag is worth a word, when refit has one.
     */
    public static function whyBound(string $flux, string $attribute): ?string
    {
        return self::BOUND_VALUES[$flux][$attribute] ?? null;
    }

    /**
     * Every Sheaf component refit needs installed, as install names.
     *
     * `x-ui.navlist.item` needs the `navlist` component, so only the top-level
     * name is returned. What each of those needs in turn is not this table's to
     * know — {@see Components::closure()} works that out from the recorded
     * registry, and refit installs the closure rather than this list.
     *
     * @return list<string>
     */
    public static function components(): array
    {
        $components = array_fill_keys(self::SUPPORTING, true);

        foreach (self::TAGS as $sheaf) {
            // `x-slot:menu` is Blade's own, not something the CLI can install.
            if (! str_starts_with($sheaf, self::PREFIX)) {
                continue;
            }

            $components[self::componentFor($sheaf)] = true;
        }

        $names = array_keys($components);

        sort($names);

        return $names;
    }

    /**
     * `x-ui.navlist.item` -> `navlist`.
     */
    public static function componentFor(string $tag): string
    {
        $name = str_starts_with($tag, self::PREFIX) ? substr($tag, strlen(self::PREFIX)) : $tag;

        return explode('.', $name)[0];
    }
}
