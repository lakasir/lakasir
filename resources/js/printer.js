/**
 * ESC/POS printer over WebUSB (driver 'usb', printerId = vendorId) or Web Bluetooth BLE
 * (driver 'bluetooth', printerId = BluetoothDevice.id). Both need Chrome/Edge; Bluetooth Classic (SPP)
 * printers are not reachable from a browser, only BLE ones.
 * The driver defaults to the one saved on /member/printer (localStorage.printer.driver), else 'usb'.
 */
class Printer {
  constructor(printerId, driver = null) {
    this.commands = '';
    this.lineWidth = 32;
    this.printerId = printerId;
    this.driver = driver ?? Printer.savedDriver();
  }

  static savedDriver() {
    try {
      return JSON.parse(localStorage.printer || '{}').driver === 'bluetooth' ? 'bluetooth' : 'usb';
    } catch (e) {
      return 'usb';
    }
  }

  /** Returns true once the commands reached the printer, false otherwise (v1 callers ignore it). */
  async print() {
    const ok = this.driver === 'bluetooth' ? await this.printBluetooth() : await this.printUsb();
    if (ok) this.clearCommands();
    return ok;
  }

  async printUsb() {
    const commands = this.getCommands();
    try {
      const devices = await navigator.usb.getDevices();
      const device = devices.find(device => device.vendorId === this.printerId);
      if (device) {
        await device.open();
        await device.selectConfiguration(1);
        await device.claimInterface(0);

        const encoder = new TextEncoder();
        const data = encoder.encode(commands);
        const endpoint = device.configuration.interfaces[0].alternate.endpoints.filter(endpoint => endpoint.direction === 'out')[0]
        await device.transferOut(endpoint.endpointNumber, data);
        await device.close();
        return true;
      } else {
        console.log('No USB device with the specified vendor ID found');
        new FilamentNotification()
          .title('You should choose the printer first in printer setting')
          .danger()
          .actions([
            new FilamentNotificationAction('Setting')
              .icon('heroicon-o-cog-6-tooth')
              .button()
              .url('/member/printer'),
          ])
          .send()
      }
    } catch (e) {
      console.error(e);
    }
    return false;
  }

  async printBluetooth() {
    try {
      const characteristic = await Printer.bluetoothCharacteristic(this.printerId);
      if (!characteristic) return false;
      const data = new TextEncoder().encode(this.getCommands());
      // BLE writes are small: send in chunks, waiting for each one so the printer buffer keeps up.
      const chunk = 100;
      for (let i = 0; i < data.length; i += chunk) {
        const part = data.slice(i, i + chunk);
        if (characteristic.properties.write) {
          await characteristic.writeValueWithResponse(part);
        } else {
          await characteristic.writeValueWithoutResponse(part);
          await new Promise(r => setTimeout(r, 20));
        }
      }
      return true;
    } catch (e) {
      console.error(e);
      Printer.bluetooth = null; // reconnect next time
      return false;
    }
  }

  /** GATT services that BLE thermal printers commonly expose (must be listed to be readable). */
  static get bluetoothServices() {
    return [
      '000018f0-0000-1000-8000-00805f9b34fb',
      'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
      '49535343-fe7d-4ae5-8fa9-9fafd205e455',
      '0000ff00-0000-1000-8000-00805f9b34fb',
      '0000fee7-0000-1000-8000-00805f9b34fb',
      '0000ae30-0000-1000-8000-00805f9b34fb',
      '0000ffe0-0000-1000-8000-00805f9b34fb',
    ];
  }

  /** Let the user pick a BLE printer (needs a click). Returns the device, connected and checked writable. */
  static async requestBluetoothPrinter() {
    const device = await navigator.bluetooth.requestDevice({
      acceptAllDevices: true,
      optionalServices: Printer.bluetoothServices,
    });
    const characteristic = await Printer.connectBluetooth(device);
    if (!characteristic) throw new Error('This Bluetooth device has no writable printer service');
    return device;
  }

  /**
   * The writable characteristic of the saved BLE printer. Reuses the connection of this page; after a reload
   * it finds the device again with getDevices() where Chrome supports it, otherwise it asks once (needs a click).
   */
  static async bluetoothCharacteristic(deviceId) {
    if (!('bluetooth' in navigator)) return null;
    const cached = Printer.bluetooth;
    if (cached && cached.device.id === deviceId && cached.device.gatt.connected) return cached.characteristic;

    let device = cached && cached.device.id === deviceId ? cached.device : null;
    if (!device && typeof navigator.bluetooth.getDevices === 'function') {
      device = (await navigator.bluetooth.getDevices()).find(d => d.id === deviceId) ?? null;
    }
    if (!device) {
      device = await navigator.bluetooth.requestDevice({
        acceptAllDevices: true,
        optionalServices: Printer.bluetoothServices,
      });
    }
    return Printer.connectBluetooth(device);
  }

  static async connectBluetooth(device) {
    const server = device.gatt.connected ? device.gatt : await device.gatt.connect();
    for (const service of await server.getPrimaryServices()) {
      for (const characteristic of await service.getCharacteristics()) {
        if (characteristic.properties.write || characteristic.properties.writeWithoutResponse) {
          Printer.bluetooth = { device, characteristic };
          return characteristic;
        }
      }
    }
    return null;
  }

  addCommand(command) {
    this.commands += command;
  }

  font(font) {
    const fonts = {
      'a': '\x1b\x4d\x00', // Font A
      'b': '\x1b\x4d\x01'  // Font B
    };
    this.addCommand(fonts[font]);
    return this;
  }

  align(align) {
    const alignments = {
      'left': '\x1b\x61\x00',
      'center': '\x1b\x61\x01',
      'right': '\x1b\x61\x02'
    };
    this.addCommand(alignments[align]);
    return this;
  }

  style(style) {
    const styles = {
      'bold': '\x1b\x45\x01',
      'underline': '\x1b\x2d\x01',
      'normal': '\x1b\x45\x00' + '\x1b\x2d\x00'
    };
    this.addCommand(styles[style ?? 'normal']);
    return this;
  }

  size(width, height) {
    this.addCommand('\x1d\x21' + String.fromCharCode((width << 4) | height));
    return this;
  }

  text(text) {
    this.addCommand(text + '\n');
    return this;
  }

  barcode(code, type) {
    const types = {
      'EAN8': '\x1d\x6b\x02'
    };
    this.addCommand(types[type] + code + '\x00');
    return this;
  }

  table(data) {
    let row = '';
    const totalTextLength = data.reduce((sum, text) => sum + text.length, 0);

    const totalPadding = this.lineWidth - totalTextLength;
    data.forEach((text, index) => {
      row += text;
      if (index < data.length) {
        for (let i = 0; i < totalPadding; i++) {
          row += ' ';
        }
      }
    });

    this.addCommand(row.trim() + '\x0A');
    return this;
  }

  tableCustom(data) {
    const totalTextLength = data.reduce((sum, text) => sum + text.text.length, 0);

    const totalPadding = this.lineWidth - totalTextLength;
    let row = '';

    data.forEach((cell, index) => {
      let style = cell.style === 'B' ? '\x1b\x45\x01' : '\x1b\x45\x00';

      row += style + cell.text;
      if (index < data.length) {
        for (let i = 0; i < totalPadding; i++) {
          row += ' ';
        }
      }
    });

    this.addCommand(row.trim() + '\x0A');
    return this;
  }

  newLine(line = 1) {
    for (let i = 0; i < line; i++) {
      this.text('\n');
    }

    return this;
  }

  cut() {
    this.addCommand('\n\n' + '\x1d\x56\x00');
    return this;
  }

  getCommands() {
    return this.commands;
  }

  clearCommands() {
    this.commands = '';
  }
}

window.Printer = Printer
