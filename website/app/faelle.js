// Eigener Kurs „Fakten prüfen“. Ort, Personen, Beitrag und Unterlagen sind erfunden.
const FALL = {
  post: [
    ['Das Jugendzentrum in Oberwaldbach ist seit heute zu.', 1, 'Ob das Haus offen hat, lässt sich mit einem Anruf klären.'],
    ['Eine Schande für die ganze Gemeinde.', 0, '„Schande“ bewertet. Das kann niemand beweisen oder widerlegen.'],
    ['Das Haus kostet 620.000 Euro im Jahr.', 1, 'Die Summe steht im Budget der Gemeinde.'],
    ['80 Prozent der Jugendlichen wollen es behalten.', 1, 'Zu jeder Umfrage gibt es eine Quelle und eine Zahl der Befragten.'],
    ['Unsere Politik interessiert sich nur für sich selbst.', 0, 'Das ist ein Urteil über Absichten. Prüfen lassen sich nur Taten.'],
  ],
  quellen: [
    ['Kommentar unter dem Beitrag', '„Stimmt alles, mein Cousin wohnt dort.“', 'kommentar'],
    ['Budget der Gemeinde', 'Jugendzentrum, laufende Kosten im Jahr: 62.000 Euro', 'budget'],
    ['Telefonat mit der Leiterin', '„Wir haben bis 31. Dezember offen. Jede Woche kommen rund 80 Jugendliche.“', 'leiterin'],
    ['Aussendung der Gemeinde', '„Aus Spargründen schließt das Jugendzentrum mit Jahresende.“', 'aussendung'],
  ],
  fragen: [
    ['Ist das Haus heute schon zu?', 2, 'Die Leiterin weiß es aus erster Hand: Das Haus hat bis 31. Dezember offen.'],
    ['Kostet es wirklich 620.000 Euro?', 1, 'Im Budget stehen 62.000 Euro. Der Beitrag hat eine Null zu viel.'],
    ['Will die Gemeinde es überhaupt schließen?', 3, 'Ja. Die Gemeinde kündigt es selbst an. Der Beitrag hat also einen wahren Kern.'],
  ],
  spuren: [
    [30, 32, 42, 14, 'Falscher Ort', 'Auf dem Schild steht Unterwaldbach. Der Beitrag handelt von Oberwaldbach.'],
    [3, 34, 23, 49, 'Falsche Jahreszeit', 'Der Baum trägt Blätter und Äpfel. Der Beitrag ist vom 12. Dezember.'],
    [77, 51, 14, 31, 'Altes Plakat', 'Das Sommerfest war 2019. Das Foto ist vermutlich Jahre alt.'],
  ],
  saetze: [
    '80 Prozent der Jugendlichen in Oberwaldbach wollen das Haus behalten.',
    'In einer Story-Umfrage stimmten acht von zehn Personen für das Haus. Für alle Jugendlichen spricht das nicht.',
    'Fast alle im Ort sind gegen die Schließung.',
  ],
};
const FALLTEILE = {
  f1: ['Was lässt sich überhaupt prüfen?', 'Ein Beitrag macht in Oberwaldbach die Runde. Trenne Behauptungen von Meinungen.'],
  f2: ['Wer weiß es aus erster Hand?', 'Vier Unterlagen liegen auf deinem Tisch. Finde zu jeder Frage die beste Quelle.'],
  f3: ['Stimmt das Foto?', 'Im Bild verstecken sich drei Hinweise, dass es nicht zum Beitrag passt.'],
  f4: ['Was sind 80 Prozent wert?', 'Eine Umfrage klingt eindeutig. Rechne nach, wer gefragt wurde.'],
  f5: ['Schreib deinen Faktencheck', 'Du hast alles beisammen. Jetzt kommt dein Urteil mit Belegen.'],
};
const FALLPRUEF = [
  ['Der wahre Betrag', /62\.?000/],
  ['Bis wann das Haus offen hat', /jahresende|31\. ?(dezember|12)|ende dezember/i],
  ['Woher du es weißt', /laut|budget|leiterin|aussendung|bestätigt|sagt/i],
  ['Was mit dem Foto oder der Umfrage nicht stimmt', /foto|bild|unterwaldbach|2019|umfrage|abstimmung/i],
];
// Fünf Minuten am Redigiertisch: Ausgangssatz, Quelle, Auftrag, mögliche Lösung, Begründung. Alles erfunden.
const REDIGIEREN = {
  r1: {
    t: 'Wer hat abgestimmt?',
    a: '80 Prozent der Jugendlichen wollen das Haus behalten.',
    q: ['Story-Umfrage von Oberwaldbach Aktuell', '„Soll das Jugendzentrum bleiben?“ 10 Stimmen: acht Ja, zwei Nein. Mitstimmen konnten alle, die die Story gesehen haben.'],
    f: 'Formuliere den Satz so um, dass die Reichweite der Umfrage klar wird.',
    l: 'In einer freiwilligen Story-Umfrage stimmten acht von zehn Teilnehmenden für den Erhalt.',
    w: 'Zehn Stimmen sprechen nicht für alle Jugendlichen. Wer mitgestimmt hat und wie viele es waren, gehört in den Satz.',
  },
  r2: {
    t: 'Tatsache oder Urteil?',
    a: 'Die Gemeinde verschwendet 180.000 Euro für Parkplätze.',
    q: ['Budget der Gemeinde', 'Neubau von 40 Parkplätzen, einmalig: 180.000 Euro'],
    f: 'Schreib nur, was die Quelle belegt.',
    l: 'Die Gemeinde baut 40 neue Parkplätze um 180.000 Euro.',
    w: '„Verschwendet“ ist ein Urteil. Du kannst jemanden zitieren, der das so sieht. Im Nachrichtensatz steht nur die Tatsache.',
  },
  r3: {
    t: 'Schon beschlossen?',
    a: 'Der neue Radweg ist beschlossen.',
    q: ['Protokoll des Verkehrsausschusses', '„Der Ausschuss empfiehlt den Radweg einstimmig. Der Gemeinderat stimmt am 14. Jänner ab.“'],
    f: 'Mach klar, wie weit die Sache wirklich ist.',
    l: 'Der Verkehrsausschuss empfiehlt den neuen Radweg. Der Gemeinderat stimmt am 14. Jänner darüber ab.',
    w: 'Eine Empfehlung ist noch kein Beschluss. Nenne, wer schon zugestimmt hat und wer noch abstimmen muss.',
  },
  r4: {
    t: 'Gleichzeitig oder deshalb?',
    a: 'Dank des Handyverbots schreiben die Schüler*innen bessere Noten.',
    q: ['Auskunft der Direktorin', '„Der Notenschnitt verbesserte sich seit Herbst von 2,6 auf 2,4. Im Herbst kamen das Handyverbot und die kostenlose Nachhilfe.“'],
    f: 'Behaupte keine Ursache, die niemand belegt hat.',
    l: 'Seit Herbst verbesserte sich der Notenschnitt von 2,6 auf 2,4. Damals führte die Schule das Handyverbot und kostenlose Nachhilfe ein.',
    w: 'Beides passierte zur selben Zeit. Ob das Verbot, die Nachhilfe oder etwas anderes geholfen hat, zeigt die Quelle nicht.',
  },
  r5: {
    t: 'Wie groß ist doppelt?',
    a: 'Die Zahl der Radunfälle hat sich verdoppelt.',
    q: ['Statistik der Polizei', 'Radunfälle in der Gemeinde: vergangenes Jahr zwei, heuer vier. Alle verliefen leicht.'],
    f: 'Hilf deinen Leser*innen, die Entwicklung richtig einzuschätzen.',
    l: 'Heuer zählte die Polizei vier leichte Radunfälle, im vergangenen Jahr waren es zwei.',
    w: '„Verdoppelt“ stimmt, klingt aber nach vielen Unfällen. Bei kleinen Zahlen sagen die Zahlen selbst mehr als das Verhältnis.',
  },
};
