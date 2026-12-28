/** Turning and moving in space: three lines of four numbers. */
export type Matrix = number[];
export const still: Matrix = [1, 0, 0, 0, 0, 1, 0, 0, 0, 0, 1, 0];

/** First the last one is done, as in the game. */
export function after(...all: Matrix[]): Matrix {
    return all.reduce((a, b) => {
        const out: number[] = [];
        for (let r = 0; r < 3; r++) for (let c = 0; c < 4; c++) out.push(a[r * 4] * b[c] + a[r * 4 + 1] * b[4 + c] + a[r * 4 + 2] * b[8 + c] + (c === 3 ? a[r * 4 + 3] : 0));
        return out;
    });
}
export const move = (x: number, y: number, z: number): Matrix => [1, 0, 0, x, 0, 1, 0, y, 0, 0, 1, z];
export const size = (x: number, y = x, z = x): Matrix => [x, 0, 0, 0, 0, y, 0, 0, 0, 0, z, 0];
export function turn(axis: 'x' | 'y' | 'z', angle: number): Matrix {
    const [c, s] = [Math.cos(angle), Math.sin(angle)];
    return axis === 'x' ? [1, 0, 0, 0, 0, c, -s, 0, 0, s, c, 0] : axis === 'y' ? [c, 0, s, 0, 0, 1, 0, 0, -s, 0, c, 0] : [c, -s, 0, 0, s, c, 0, 0, 0, 0, 1, 0];
}
export const degrees = (angle: number) => (angle * Math.PI) / 180;
export function quaternion([x, y, z, w]: number[]): Matrix {
    return [1 - 2 * (y * y + z * z), 2 * (x * y - z * w), 2 * (x * z + y * w), 0, 2 * (x * y + z * w), 1 - 2 * (x * x + z * z), 2 * (y * z - x * w), 0, 2 * (x * z - y * w), 2 * (y * z + x * w), 1 - 2 * (x * x + y * y), 0];
}
export const point = (m: Matrix, [x, y, z]: number[]): number[] => [m[0] * x + m[1] * y + m[2] * z + m[3], m[4] * x + m[5] * y + m[6] * z + m[7], m[8] * x + m[9] * y + m[10] * z + m[11]];
/** Where a surface looks after it was turned and stretched, one long. */
export function facing(m: Matrix, [x, y, z]: number[]): number[] {
    const [a, b, c, , d, e, f, , g, h, i] = m;
    const out = [(e * i - f * h) * x + (f * g - d * i) * y + (d * h - e * g) * z, (c * h - b * i) * x + (a * i - c * g) * y + (b * g - a * h) * z, (b * f - c * e) * x + (c * d - a * f) * y + (a * e - b * d) * z];
    const turned = a * (e * i - f * h) - b * (d * i - f * g) + c * (d * h - e * g) < 0 ? -1 : 1;
    const long = Math.hypot(...out) || 1;
    return out.map((one) => (one * turned) / long);
}
