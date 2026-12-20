<?php

declare(strict_types=1);

// F8: còpies de seguretat, dades de la família (RGPD) i consum.
return [
    // Còpies de seguretat
    'Còpies de seguretat' => 'Copias de seguridad',
    'Ja hi ha una còpia en cua o en curs.' => 'Ya hay una copia en cola o en curso.',
    'Còpia programada. Es farà en menys d\'un minut (cron del worker).' => 'Copia programada. Se hará en menos de un minuto (cron del worker).',
    'Diària' => 'Diaria',
    'Manual' => 'Manual',
    'Abans d\'una actualització' => 'Antes de una actualización',
    ':n MB' => ':n MB',
    ':n KB' => ':n KB',
    'Cada nit a les 2:40 es fa una còpia de la base de dades i es guarden les dels últims :days dies. Les fotos no s\'hi inclouen: es tornen a baixar dels proveïdors si cal.' => 'Cada noche a las 2:40 se hace una copia de la base de datos y se guardan las de los últimos :days días. Las fotos no se incluyen: se vuelven a descargar de los proveedores si hace falta.',
    'Fes una còpia ara' => 'Hacer una copia ahora',
    'Hi ha una còpia en cua o en curs. Recarrega la pàgina d\'aquí a un minut.' => 'Hay una copia en cola o en curso. Recarga la página dentro de un minuto.',
    'L\'última còpia demanada ha fallat: :error' => 'La última copia solicitada ha fallado: :error',
    'Les còpies contenen les dades privades de totes les famílies, per això no es poden descarregar des d\'aquí. Per restaurar-ne una, al servidor: php bin/backup.php --restore=<fitxer>.' => 'Las copias contienen los datos privados de todas las familias, por eso no se pueden descargar desde aquí. Para restaurar una, en el servidor: php bin/backup.php --restore=<archivo>.',
    'Còpies guardades' => 'Copias guardadas',
    'Mida' => 'Tamaño',
    'Fitxer' => 'Archivo',
    'Encara no hi ha cap còpia.' => 'Todavía no hay ninguna copia.',
    // Dades de la família (RGPD)
    'Dades de la família' => 'Datos de la familia',
    'Escriu el nom de la família exactament com surt a dalt.' => 'Escribe el nombre de la familia exactamente como aparece arriba.',
    'La família :name s\'ha esborrat amb totes les seves dades.' => 'La familia :name se ha eliminado con todos sus datos.',
    'Dades de la família :name exportades de Viatges el :date.' => 'Datos de la familia :name exportados de Viatges el :date.',
    'familia.json: la família i els membres.' => 'familia.json: la familia y los miembros.',
    'registre.json: les accions registrades de la família.' => 'registre.json: las acciones registradas de la familia.',
    'dades/: un fitxer per taula, en format JSON (els imports són en cèntims).' => 'dades/: un archivo por tabla, en formato JSON (los importes están en céntimos).',
    'La família i el teu compte s\'han esborrat. Gràcies per haver fet servir Viatges.' => 'La familia y tu cuenta se han eliminado. Gracias por haber usado Viatges.',
    'Dades de :em' => 'Datos de :em',
    'Exporta les dades' => 'Exportar los datos',
    'Un fitxer ZIP amb totes les dades de la família en format JSON: membres, viatgers, preferències, calendari, propostes, vots, viatges fets, comparticions i el registre d\'accions. No inclou contrasenyes.' => 'Un archivo ZIP con todos los datos de la familia en formato JSON: miembros, viajeros, preferencias, calendario, propuestas, votos, viajes hechos, compartidos y el registro de acciones. No incluye contraseñas.',
    'Descarrega el ZIP' => 'Descargar el ZIP',
    'Esborra la família' => 'Eliminar la familia',
    'S\'esborraran ara mateix i per sempre totes les dades de :name. Abans, descarrega\'n una còpia si la vols conservar.' => 'Se eliminarán ahora mismo y para siempre todos los datos de :name. Antes, descarga una copia si la quieres conservar.',
    'Les comparticions que heu enviat deixaran de ser visibles i els vostres comentaris s\'esborraran.' => 'Las propuestas que habéis compartido dejarán de ser visibles y vuestros comentarios se eliminarán.',
    'Les propostes que altres famílies ja han adaptat a les seves dates es queden, però sense cap enllaç amb vosaltres.' => 'Las propuestas que otras familias ya han adaptado a sus fechas se quedan, pero sin ningún enlace con vosotros.',
    'També s\'esborraran els comptes que no són de cap altra família: :names.' => 'También se eliminarán las cuentas que no son de ninguna otra familia: :names.',
    'Les còpies de seguretat de la plataforma conserven les dades fins a :days dies; després desapareixen.' => 'Las copias de seguridad de la plataforma conservan los datos hasta :days días; después desaparecen.',
    'Escriu el nom de la família (:name)' => 'Escribe el nombre de la familia (:name)',
    'Esborra la família definitivament' => 'Eliminar la familia definitivamente',
    'Descarrega una còpia de totes les dades de la família o esborra-les definitivament.' => 'Descarga una copia de todos los datos de la familia o elimínalos definitivamente.',
    'Exporta o esborra les dades' => 'Exportar o eliminar los datos',
];
