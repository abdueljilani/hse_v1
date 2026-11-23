import React, { useEffect, useRef } from 'react';

// Nafusah symbol (two flames). Paths from the supplied noo-symbol-3d.svg; the baked extrusion of that file
// is rebuilt here as real 3D layers so the depth changes when the logo rotates.
const VIEWBOX = '60 25 360 450';
const YELLOW = 'M156.5,153.0C153.9,154.8 149.0,158.5 142.2,165.0C135.5,171.5 123.4,183.5 116.0,192.2C108.6,201.0 102.3,210.8 98.0,217.5C93.7,224.2 92.7,226.5 90.0,232.5C87.3,238.5 84.0,247.0 82.0,253.5C80.0,260.0 78.8,263.4 78.0,271.5C77.2,279.6 77.0,296.9 77.0,302.2C77.0,307.6 77.7,301.2 78.0,303.5C78.3,305.8 77.8,310.5 79.0,316.2C80.2,322.0 82.3,330.9 85.0,338.2C87.7,345.6 91.7,353.9 95.0,360.2C98.3,366.6 100.5,370.0 105.0,376.2C109.5,382.5 115.4,390.6 122.0,397.5C128.6,404.4 137.2,412.0 144.5,417.8C151.8,423.5 158.7,427.9 165.5,431.8C172.3,435.6 180.2,438.8 185.5,440.8C190.8,442.8 194.0,443.2 197.5,443.8C201.0,444.2 204.2,444.5 206.2,443.8C208.3,443.0 208.0,442.3 209.8,439.2C211.5,436.2 214.2,431.2 216.8,425.2C219.2,419.2 222.9,409.2 224.8,403.2C226.6,397.2 227.2,393.0 227.8,389.2C228.2,385.5 227.6,382.2 227.8,380.5C227.9,378.8 228.8,382.4 228.8,379.2C228.8,376.1 228.9,368.0 227.8,361.5C226.6,355.0 224.1,346.7 221.8,340.5C219.4,334.3 217.1,330.2 213.8,324.5C210.4,318.8 209.6,317.2 201.8,306.5C193.9,295.8 174.8,272.3 166.8,260.2C158.8,248.2 156.8,241.9 153.8,234.2C150.8,226.6 149.8,220.4 148.8,214.2C147.8,208.1 147.8,200.5 147.8,197.5C147.8,194.5 148.6,198.1 148.8,196.2C148.9,194.4 148.6,188.3 148.8,186.5C148.9,184.7 149.4,187.1 149.8,185.2C150.1,183.4 149.4,180.7 150.8,175.5C152.1,170.3 156.8,158.0 157.8,154.2C158.7,150.5 159.1,151.2 156.5,153.0Z';
const BLACK = 'M287.5,39.5C284.5,41.2 274.1,55.7 266.0,67.5C257.9,79.3 245.0,100.3 239.0,110.5C233.0,120.7 232.8,122.2 230.0,128.5C227.2,134.8 224.3,140.8 222.0,148.5C219.7,156.2 217.0,166.7 216.0,174.5C215.0,182.3 215.5,189.5 216.0,195.2C216.5,201.0 217.8,205.1 219.0,209.2C220.2,213.4 220.0,214.4 223.0,220.2C226.0,226.1 229.7,234.0 237.0,244.2C244.3,254.5 259.7,272.0 267.0,281.5C274.3,291.0 277.0,295.0 281.0,301.5C285.0,308.0 288.2,313.7 291.0,320.5C293.8,327.3 296.7,336.9 298.0,342.5C299.3,348.1 298.7,352.1 299.0,354.2C299.3,356.4 300.0,349.7 300.0,355.5C300.0,361.3 300.2,379.1 299.0,389.2C297.8,399.4 295.2,408.2 293.0,416.2C290.8,424.2 288.0,432.0 286.0,437.2C284.0,442.5 281.8,445.4 281.0,447.5C280.2,449.6 277.8,451.0 281.0,449.8C284.2,448.5 292.7,444.2 300.2,439.8C307.8,435.2 318.5,428.2 326.2,422.8C334.0,417.2 340.2,412.3 346.5,406.8C352.8,401.2 359.4,394.2 363.8,389.5C368.1,384.8 369.4,383.1 372.8,378.2C376.1,373.4 380.8,366.2 383.8,360.2C386.8,354.2 388.9,348.8 390.8,342.2C392.6,335.8 394.2,328.5 394.8,321.2C395.2,314.0 394.6,304.8 393.8,298.5C392.9,292.2 391.6,288.7 389.8,283.5C387.9,278.3 386.4,274.2 382.8,267.5C379.1,260.8 378.2,257.7 367.8,243.5C357.2,229.3 330.2,196.3 319.8,182.2C309.2,168.2 309.4,167.6 304.8,159.2C300.1,150.9 294.9,140.1 291.8,132.2C288.6,124.4 287.1,117.2 285.8,112.2C284.4,107.2 284.1,105.0 283.8,102.2C283.4,99.5 283.9,96.8 283.8,95.5C283.6,94.2 282.9,99.1 282.8,94.2C282.6,89.4 282.6,71.3 282.8,66.5C282.9,61.7 283.6,66.8 283.8,65.2C283.9,63.8 283.1,61.8 283.8,57.5C284.4,53.2 290.5,37.8 287.5,39.5Z';

const DEPTH_LAYERS = 16;   // number of slices forming the thickness
const LAYER_GAP = 1.1;     // px between slices
const MAX_TILT_Y = 32;     // degrees, left/right
const MAX_TILT_X = 22;     // degrees, up/down

// Side colours darken towards the back so the edge reads as a solid, lit volume.
const mix = (a, b, t) => `rgb(${a.map((v, i) => Math.round(v + (b[i] - v) * t)).join(',')})`;
const YELLOW_SIDE = [[200, 130, 0], [110, 66, 0]];
const BLACK_SIDE = [[58, 62, 68], [6, 6, 7]];

export default function Logo3D({ size = 150 }) {
    const rotor = useRef(null);
    const shadow = useRef(null);

    useEffect(() => {
        const el = rotor.current;
        if (!el) return undefined;
        const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
        const resting = { x: 8, y: -16 };
        if (reduce) {
            el.style.transform = `rotateX(${resting.x}deg) rotateY(${resting.y}deg)`;
            return undefined;
        }

        let target = { ...resting };
        let current = { ...resting };
        let lastMove = 0;
        let frame;

        const onMove = (e) => {
            const p = e.touches ? e.touches[0] : e;
            const nx = (p.clientX / window.innerWidth) * 2 - 1;   // -1 … 1
            const ny = (p.clientY / window.innerHeight) * 2 - 1;
            target = { x: -ny * MAX_TILT_X, y: nx * MAX_TILT_Y };
            lastMove = performance.now();
        };

        const tick = (t) => {
            // Idle for 2.5s: drift slowly around the resting pose.
            if (t - lastMove > 2500) {
                target = { x: resting.x + Math.sin(t / 1700) * 7, y: resting.y + Math.sin(t / 2300) * 18 };
            }
            current.x += (target.x - current.x) * 0.08;
            current.y += (target.y - current.y) * 0.08;
            el.style.transform = `rotateX(${current.x.toFixed(2)}deg) rotateY(${current.y.toFixed(2)}deg)`;
            if (shadow.current) {
                shadow.current.style.transform = `translateX(${(current.y * 0.6).toFixed(1)}px) scaleX(${(1 - Math.abs(current.y) / 140).toFixed(3)})`;
            }
            frame = requestAnimationFrame(tick);
        };

        window.addEventListener('pointermove', onMove, { passive: true });
        window.addEventListener('touchmove', onMove, { passive: true });
        frame = requestAnimationFrame(tick);
        return () => {
            cancelAnimationFrame(frame);
            window.removeEventListener('pointermove', onMove);
            window.removeEventListener('touchmove', onMove);
        };
    }, []);

    const layers = Array.from({ length: DEPTH_LAYERS }, (_, i) => {
        const t = (i + 1) / DEPTH_LAYERS;
        return (
            <svg key={i} className="l3d-layer" viewBox={VIEWBOX} aria-hidden="true" style={{ transform: `translateZ(${-(i + 1) * LAYER_GAP}px)` }}>
                <path d={BLACK} fill={mix(...BLACK_SIDE, t)} />
                <path d={YELLOW} fill={mix(...YELLOW_SIDE, t)} />
            </svg>
        );
    });

    return (
        <div className="l3d" style={{ width: size, height: size * 1.25 }} role="img" aria-label="Nafusah Oil Operations">
            <div className="l3d-rotor" ref={rotor}>
                {layers}
                <svg className="l3d-layer l3d-face" viewBox={VIEWBOX} aria-hidden="true">
                    <defs>
                        <linearGradient id="l3dY" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor="#FFE07A" /><stop offset=".45" stopColor="#FDB200" /><stop offset="1" stopColor="#D98A00" /></linearGradient>
                        <linearGradient id="l3dB" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stopColor="#4A4F57" /><stop offset=".35" stopColor="#16181B" /><stop offset="1" stopColor="#000" /></linearGradient>
                        <linearGradient id="l3dShine" x1="0" y1="0" x2="1" y2="0"><stop offset="0" stopColor="#fff" stopOpacity=".5" /><stop offset=".6" stopColor="#fff" stopOpacity="0" /></linearGradient>
                        <clipPath id="l3dYc"><path d={YELLOW} /></clipPath>
                        <clipPath id="l3dBc"><path d={BLACK} /></clipPath>
                    </defs>
                    <path d={BLACK} fill="url(#l3dB)" />
                    <g clipPath="url(#l3dBc)"><rect x="216" y="40" width="80" height="420" fill="url(#l3dShine)" /></g>
                    <path d={YELLOW} fill="url(#l3dY)" />
                    <g clipPath="url(#l3dYc)"><rect x="77" y="150" width="55" height="300" fill="url(#l3dShine)" /></g>
                </svg>
            </div>
            <span className="l3d-shadow" ref={shadow} aria-hidden="true" />
        </div>
    );
}
