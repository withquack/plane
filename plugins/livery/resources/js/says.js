/* How a size, a number of things and the time of day are said. */

/** A size in words, as ServerFiles::bytes. */
export const bytes = (size) => {
    const units = ['B', 'KiB', 'MiB', 'GiB', 'TiB'];
    let step = 0;
    while (size >= 1024 && step < units.length - 1) {
        size /= 1024;
        step += 1;
    }
    return `${step && size < 100 && size.toFixed(1) !== `${Math.round(size)}.0` ? size.toFixed(1) : Math.round(size)} ${units[step]}`;
};

export const counted = (count, one, many = `${one}s`) => `${count.toLocaleString('en-US')} ${count === 1 ? one : many}`;

export const clock = () => new Date().toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' });
