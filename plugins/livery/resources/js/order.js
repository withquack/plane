/*
 * The order of a folder's rows on Files, as its list comes (ServerFiles::listing): folders first, then files, each by its name as
 * PHP's strnatcasecmp has it. The page puts rows in where they go, such as that of a file on its way up, and the list that is
 * read once it is there has it in the same place, so nothing moves then (files.js). tests/order.php holds the two to each other.
 */

/** A name in what its place goes by: numbers by how much they are, but for one that begins with a 0 further in, and else as in ASCII, whatever the case of its letters. White space counts right after a number and at the very end alone. */
export const partsOf = (name) =>
    name
        .replace(/^0+(?=\d)/, '')
        .replace(/(\d)[\t-\r ]/g, '$1\u0000')
        .replace(/[\t-\r ]+$/, '\u0000')
        .replace(/[a-z]+/g, (letters) => letters.toUpperCase())
        .match(/\d+|[^\d\t-\r ]/g) ?? [];
export const byName = (a, b) => {
    for (let at = 0; at < a.length && at < b.length; at += 1) {
        const [x, y] = [a[at], b[at]];
        if (x === y) continue;
        return (/^[1-9]/.test(x) && /^[1-9]/.test(y) && x.length - y.length) || (x > y ? 1 : -1);
    }
    return a.length - b.length;
};

/** A row beside what its place goes by, its name or the one it stands there by still (as). That is taken from each once, as there may be thousands. */
export const placed = (row) => ({ row, folder: row.kind === 'folder', parts: partsOf(row.as ?? row.name) });
export const inOrder = (one, other) => other.folder - one.folder || byName(one.parts, other.parts);

/** A list in that order with some more in it, each where it goes. */
export const withThem = (list, some) => {
    if (!some.length) return list;
    const more = some.map(placed).sort(inOrder);
    const rows = [];
    let next = 0;
    for (const one of list.map(placed)) {
        while (next < more.length && inOrder(more[next], one) < 0) rows.push(more[next++].row);
        rows.push(one.row);
    }
    return [...rows, ...more.slice(next).map(({ row }) => row)];
};
