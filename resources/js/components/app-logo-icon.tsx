import type { SVGAttributes } from 'react';

/**
 * Tanda "E" dari logo resmi Educore (BRAND-001 §3, file owner 2026-12-11).
 * Batang biru dan segitiga biru muda berwarna tetap; dua lengkung memakai `currentColor` supaya terbaca di
 * latar terang (abu gelap) maupun gelap (terang). Atur warnanya lewat kelas teks, mis. `text-foreground`.
 */
export default function AppLogoIcon(props: SVGAttributes<SVGElement>) {
    return (
        <svg
            viewBox="1057 6729 2767 3879"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden
            {...props}
        >
            <rect
                x="1057.24"
                y="6729.21"
                width="1332.57"
                height="3878.31"
                fill="#5A6BF2"
            />
            <path
                fill="#96AFD8"
                d="M2371.74 8649.27l-0.25 25.36c135.42,56.99 525.48,461.68 725.39,581.76l-1.38 -1196.77c-99.12,50.14 -99.17,75.18 -180.49,141.06l-348.99 293.42c-70.78,56 -117.3,120.44 -194.28,155.17z"
            />
            <path
                fill="currentColor"
                d="M2406.6 6895.58c19.61,362.56 286.52,696.51 458.4,833.45 267.97,213.51 486.09,316.86 930.92,340.53l11.21 -1340.34 -1417 3.36 16.47 163z"
            />
            <path
                fill="currentColor"
                d="M2407.25 10430.51l-25.06 166.49 1441.79 7.45 -2.57 -1338.63c-685.6,-27.93 -1357.54,571.52 -1414.16,1164.69z"
            />
        </svg>
    );
}
