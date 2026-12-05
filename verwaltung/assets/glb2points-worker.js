/* SimplePage – Web Worker für glb2points.js: rechnet die Umwandlung .glb → Punktwolke abseits des Tabs,
   damit die Verwaltung auch bei großen Modellen (80 MB+) bedienbar bleibt. Die Logik steckt in glb2points.js
   (erkennt die Worker-Umgebung selbst, meldet „ready“ und beantwortet { cmd: 'convert', buffer, opts }). */
/* global importScripts */
importScripts('glb2points.js' + (self.location.search || ''));
