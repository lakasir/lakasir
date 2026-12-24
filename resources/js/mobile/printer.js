/**
 * ESC/POS printing for the mobile app: resources/js/printer.js (window.Printer, shared with the
 * Filament panel) plus the two helpers the Filament custom script defines globally.
 */
import '../printer.js'

window.getPrinter ??= () => {
  try {
    return localStorage.printer ? JSON.parse(localStorage.printer) : undefined
  } catch (e) {
    return undefined
  }
}

window.moneyFormat ??= (number) => window.appMoney(number)
