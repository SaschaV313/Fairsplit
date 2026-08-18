import type { Metadata } from "next";
import "./globals.css";
export const metadata: Metadata={title:"Fairsplit Gruppenabrechnung",description:"Einnahmen und Ausgaben fair in Gruppen und Familien teilen.",other:{"codex-preview":"development"},icons:{icon:"/favicon.svg",shortcut:"/favicon.svg"}};
export default function RootLayout({children}:Readonly<{children:React.ReactNode}>){return <html lang="de"><body>{children}</body></html>}
