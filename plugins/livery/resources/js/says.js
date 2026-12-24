/* How a size, a number of things, a few of them and the time of day are said. */

/** A size in words, as ServerFiles::bytes. */
export const bytes = (size) => {
    const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    let step = 0;
    while (size >= 1024 && step < units.length - 1) {
        size /= 1024;
        step += 1;
    }
    return `${step && size < 100 && size.toFixed(1) !== `${Math.round(size)}.0` ? size.toFixed(1) : Math.round(size).toLocaleString('en-US')} ${units[step]}`;
};

export const counted = (count, one, many = `${one}s`) => `${count.toLocaleString('en-US')} ${count === 1 ? one : many}`;

/** "one, two and three". */
export const listed = (all) => (all.length > 1 ? `${all.slice(0, -1).join(', ')} and ${all.at(-1)}` : `${all[0] ?? ''}`);

export const clock = () => new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });

export const pad = (number) => String(number).padStart(2, '0');

/** A moment to the second, "01:28:20", as the server's log has it. */
export const hms = (at) => `${pad(at.getHours())}:${pad(at.getMinutes())}:${pad(at.getSeconds())}`;
