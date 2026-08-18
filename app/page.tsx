"use client";

import { useState } from "react";

type View = "overview" | "activity" | "people" | "settle";
type Activity = { icon:string; title:string; meta:string; amount:string; share:string; tone:string };

const activities: Activity[] = [
  {icon:"⌂",title:"Ferienhaus",meta:"Heute · bezahlt von Sascha",amount:"− 1.280,00 €",share:"Dein Anteil 320,00 €",tone:"coral"},
  {icon:"♨",title:"Abendessen im Hafen",meta:"Gestern · bezahlt von Familie Klein",amount:"− 186,40 €",share:"Dein Anteil 46,60 €",tone:"violet"},
  {icon:"↙",title:"Kaution zurück",meta:"12. Aug · Einnahme vom Vermieter",amount:"+ 300,00 €",share:"Dein Anteil 75,00 €",tone:"mint"},
  {icon:"⛽",title:"Tanken",meta:"11. Aug · bezahlt von Miriam",amount:"− 92,80 €",share:"Dein Anteil 23,20 €",tone:"blue"},
];
const people = [
  {name:"Sascha",initials:"SV",amount:"+ 428,60 €",status:"bekommt",color:"#174c45",kind:"Einzelperson"},
  {name:"Familie Klein",initials:"FK",amount:"+ 112,20 €",status:"bekommt",color:"#7357b6",kind:"Familie · 2 Mitglieder"},
  {name:"Miriam",initials:"MS",amount:"− 286,40 €",status:"schuldet",color:"#d56752",kind:"Einzelperson"},
  {name:"Tobias",initials:"TB",amount:"− 254,40 €",status:"schuldet",color:"#2d71a8",kind:"Einzelperson"},
];

export default function Home(){
  const [view,setView]=useState<View>("overview");
  const [modal,setModal]=useState(false);
  const [saved,setSaved]=useState(false);
  const titles={overview:"Übersicht",activity:"Aktivitäten",people:"Personen & Familien",settle:"Abrechnen"};
  return <main className="shell">
    <aside className="sidebar">
      <a className="brand" href="#"><span>F</span>Fairsplit</a>
      <div className="trip"><div className="trip-art">☀<b>≈</b></div><div><small>AKTIVE GRUPPE</small><strong>Sizilien 2026</strong><em>8 Personen · 3 Familien</em></div><button>⌄</button></div>
      <nav>{[["overview","⌂","Übersicht"],["activity","≡","Aktivitäten"],["people","♙","Personen & Familien"],["settle","↔","Abrechnen"]].map(([id,icon,label])=><button key={id} className={view===id?"active":""} onClick={()=>setView(id as View)}><span>{icon}</span>{label}</button>)}</nav>
      <div className="grow"/><button className="settings"><span>⚙</span>Einstellungen</button>
      <div className="profile"><Avatar initials="SV" color="#174c45"/><div><strong>Sascha V.</strong><small>s*****@example.de</small></div><button>•••</button></div>
    </aside>
    <section className="content">
      <header className="topbar"><div><p>Sizilien 2026</p><h1>{titles[view]}</h1></div><div><button className="icon">⌁</button><button className="secondary">＋ Einladen</button><button className="primary" onClick={()=>{setSaved(false);setModal(true)}}>＋ Buchung</button></div></header>
      {view==="overview"&&<Overview onAdd={()=>setModal(true)}/>} {view==="activity"&&<ActivityView/>} {view==="people"&&<PeopleView/>} {view==="settle"&&<SettleView/>}
    </section>
    {modal&&<BookingModal saved={saved} close={()=>setModal(false)} save={()=>setSaved(true)}/>} 
  </main>
}

function Overview({onAdd}:{onAdd:()=>void}){return <div className="page">
  <section className="summaries"><article className="balance-hero"><small>DEIN SALDO</small><h2>+ 428,60 €</h2><p>Du bekommst insgesamt Geld zurück.</p><button onClick={onAdd}>Ausgabe hinzufügen　→</button><i/><i/></article><Stat icon="↗" label="DU HAST BEZAHLT" amount="1.614,80 €" note="für die Gruppe" tone="green"/><Stat icon="↘" label="DEIN ANTEIL" amount="1.186,20 €" note="an allen Buchungen" tone="peach"/></section>
  <section className="two-col"><article className="panel"><PanelTitle title="Letzte Aktivitäten" action="Alle anzeigen"/>{activities.map(a=><ActivityRow key={a.title} {...a}/>)}</article><article className="panel balance-list"><PanelTitle title="Gruppensalden" action="Details"/>{people.map(p=><div className="person-balance" key={p.name}><Avatar initials={p.initials} color={p.color}/><div><strong>{p.name}</strong><small>{p.status}</small></div><b className={p.amount.startsWith("+")?"positive":"negative"}>{p.amount}</b></div>)}<footer><span>Gesamtausgaben</span><strong>2.436,00 €</strong></footer></article></section>
  <section className="settle-banner"><span>↔</span><div><strong>Bereit zum Abrechnen?</strong><p>Mit 3 Zahlungen sind alle Salden ausgeglichen.</p></div><button>Vorschlag ansehen　→</button></section>
 </div>}
function Stat({icon,label,amount,note,tone}:{icon:string;label:string;amount:string;note:string;tone:string}){return <article className="stat"><span className={tone}>{icon}</span><div><small>{label}</small><strong>{amount}</strong><em>{note}</em></div></article>}
function PanelTitle({title,action}:{title:string;action:string}){return <header className="panel-title"><h2>{title}</h2><button>{action}　→</button></header>}
function ActivityRow(a:Activity){return <div className="activity-row"><span className={`activity-icon ${a.tone}`}>{a.icon}</span><div><strong>{a.title}</strong><small>{a.meta}</small></div><div><b className={a.amount.startsWith("+")?"positive":""}>{a.amount}</b><small>{a.share}</small></div><button>›</button></div>}
function Avatar({initials,color}:{initials:string;color:string}){return <span className="avatar" style={{background:color}}>{initials}</span>}

function ActivityView(){return <div className="page narrow"><div className="filters"><button className="active">Alle</button><button>Ausgaben</button><button>Einnahmen</button><span/><label>Sortierung <select><option>Neueste zuerst</option></select></label></div><article className="panel"><PanelTitle title="August 2026" action="2.436,00 €"/>{activities.concat(activities.slice(1,3)).map((a,i)=><ActivityRow key={a.title+i} {...a}/>)}</article></div>}
function PeopleView(){return <div className="page people-grid">{people.map(p=><article className="person-card" key={p.name}><Avatar initials={p.initials} color={p.color}/><div><h3>{p.name}</h3><p>{p.kind}</p></div><span>✓ registriert</span><button>Details</button></article>)}<article className="person-card invite"><i>＋</i><h3>Person oder Familie</h3><p>Mit einem sicheren Link einladen</p><button>Jetzt einladen</button></article></div>}
function SettleView(){return <div className="page settle-grid"><article className="panel"><PanelTitle title="Minimaler Ausgleich" action="3 Zahlungen"/><Payment initials="MS" color="#d56752" from="Miriam" to="Sascha" amount="286,40 €" provider="PayPal"/><Payment initials="TB" color="#2d71a8" from="Tobias" to="Sascha" amount="142,20 €" provider="Wero"/><Payment initials="TB" color="#2d71a8" from="Tobias" to="Familie Klein" amount="112,20 €" provider="Wero"/></article><aside className="info"><span>i</span><h3>So funktioniert die Abrechnung</h3><p>Fairsplit berechnet den kürzesten Zahlungsweg. Zahlungsanbieter öffnen sich erst nach deiner Bestätigung.</p><small>Die App bewegt selbst kein Geld.</small></aside></div>}
function Payment({initials,color,from,to,amount,provider}:{initials:string;color:string;from:string;to:string;amount:string;provider:string}){return <div className="payment"><Avatar initials={initials} color={color}/><div><strong>{from}</strong><small>zahlt an {to}</small></div><b>{amount}</b><button>{provider}</button></div>}

function BookingModal({saved,close,save}:{saved:boolean;close:()=>void;save:()=>void}){return <div className="backdrop" onMouseDown={e=>e.target===e.currentTarget&&close()}><section className="modal" role="dialog" aria-modal="true">{saved?<div className="success"><span>✓</span><h2>Buchung gespeichert</h2><p>Die Gruppensalden wurden neu berechnet.</p><button className="primary" onClick={close}>Fertig</button></div>:<><header><div><small>NEUE BUCHUNG</small><h2>Ausgabe erfassen</h2></div><button onClick={close}>×</button></header><div className="toggle"><button className="active">Ausgabe</button><button>Einnahme</button></div><label>Beschreibung<input defaultValue="Supermarkt"/></label><div className="fields"><label>Betrag<div className="money"><input defaultValue="124,80"/><span>EUR</span></div></label><label>Datum<input type="date" defaultValue="2026-08-18"/></label></div><label>Bezahlt von<select defaultValue="Sascha"><option>Sascha</option><option>Familie Klein</option><option>Miriam</option><option>Tobias</option></select></label><fieldset><legend>Aufteilen auf</legend><p>Gleiche Anteile · 4 Einheiten</p><div>{people.map(p=><label key={p.name}><input type="checkbox" defaultChecked/><span>✓</span>{p.name}</label>)}</div></fieldset><footer><button className="secondary" onClick={close}>Abbrechen</button><button className="primary" onClick={save}>124,80 € speichern</button></footer></>}</section></div>}
