import 'dart:convert';
import 'dart:io';

import 'package:flutter/material.dart';

import '../core/network/api_exception.dart';
import '../core/services/foto_service.dart';
import '../core/theme/app_theme.dart';
import '../models/cliente.dart';
import '../repositories/cliente_repository.dart';
import '../state/app_scope.dart';
import '../widgets/boton_modo_oscuro.dart';
import '../widgets/boton_sync.dart';
import '../widgets/chip_ruta.dart';
import '../widgets/menu_lateral.dart';
import 'crear_credito_screen.dart';

/// Formulario para crear o editar un cliente.
///
/// Replica el formulario del panel web (ClientesResource): tipo y numero de
/// documento, nombre, apellido, celular, direccion, referencias/alias, y los
/// campos opcionales (telefono, direccion 2, ciudad), ademas de las fotos y el
/// estado activo/inactivo.
class ClienteFormScreen extends StatefulWidget {
  const ClienteFormScreen({super.key, this.cliente});

  /// Si viene, la pantalla trabaja en modo edicion.
  final Cliente? cliente;

  @override
  State<ClienteFormScreen> createState() => _ClienteFormScreenState();
}

class _ClienteFormScreenState extends State<ClienteFormScreen> {
  final _formKey = GlobalKey<FormState>();

  final _documento = TextEditingController();
  final _nombre = TextEditingController();
  final _apellido = TextEditingController();
  final _celular = TextEditingController();
  final _direccion = TextEditingController();
  final _referencias = TextEditingController();
  final _telefono = TextEditingController();
  final _direccion2 = TextEditingController();
  final _ciudad = TextEditingController();

  int? _idTipoDocumento;
  bool _activo = true;
  bool _guardando = false;
  bool _inicializado = false;

  /// "Crear crédito después de guardar" (mismo toggle del web, solo al crear).
  bool _crearCredito = true;

  /// Foto nueva elegida en este formulario (ruta local). Las existentes se
  /// conservan tal cual si no se reemplazan.
  String? _foto1Path;
  String? _foto2Path;

  bool get _esEdicion => widget.cliente != null;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_inicializado) return;
    _inicializado = true;

    final estado = AppScope.of(context);
    final cliente = widget.cliente;
    if (cliente != null) {
      _documento.text = cliente.numeroDocumento ?? '';
      _nombre.text = cliente.nombre ?? '';
      _apellido.text = cliente.apellido ?? '';
      _celular.text = cliente.celular ?? '';
      _direccion.text = cliente.direccion ?? '';
      _referencias.text = cliente.nombreNegocio ?? '';
      _telefono.text = cliente.telefono ?? '';
      _direccion2.text = cliente.direccion2 ?? '';
      _ciudad.text = cliente.ciudad ?? '';
      _activo = cliente.activo;
      _idTipoDocumento = cliente.idTipoDocumento;
    }

    _idTipoDocumento ??= _documentoPorDefecto(estado.catalogo.tiposDocumento);
  }

  /// Tipo de documento por defecto: DNI (igual que el web).
  static int? _documentoPorDefecto(List<dynamic> tipos) {
    for (final tipo in tipos) {
      if (tipo.nombre.toString().toUpperCase() == 'DNI') return tipo.id as int;
    }
    return tipos.isEmpty ? null : tipos.first.id as int;
  }

  @override
  void dispose() {
    _documento.dispose();
    _nombre.dispose();
    _apellido.dispose();
    _celular.dispose();
    _direccion.dispose();
    _referencias.dispose();
    _telefono.dispose();
    _direccion2.dispose();
    _ciudad.dispose();
    super.dispose();
  }

  Future<void> _tomarFoto(bool esPrimera) async {
    final ruta = await FotoService.capturar(camara: true);
    if (ruta == null || !mounted) return;
    setState(() {
      if (esPrimera) {
        _foto1Path = ruta;
      } else {
        _foto2Path = ruta;
      }
    });
  }

  Future<String?> _aBase64(String? ruta) async {
    if (ruta == null || ruta.isEmpty) return null;
    final bytes = await File(ruta).readAsBytes();
    return 'data:image/jpeg;base64,${base64Encode(bytes)}';
  }

  Future<void> _guardar() async {
    if (!(_formKey.currentState?.validate() ?? false)) return;
    if (_idTipoDocumento == null) {
      _aviso('Selecciona el tipo de documento.');
      return;
    }

    setState(() => _guardando = true);

    final estado = AppScope.of(context);
    try {
      final datos = DatosCliente(
        idTipoDocumento: _idTipoDocumento!,
        numeroDocumento: _documento.text.trim(),
        nombre: _nombre.text.trim(),
        apellido: _apellido.text.trim(),
        celular: _celular.text.trim(),
        telefono: _telefono.text.trim(),
        direccion: _direccion.text.trim(),
        direccion2: _direccion2.text.trim(),
        ciudad: _ciudad.text.trim(),
        nombreNegocio: _referencias.text.trim(),
        activo: _activo,
        foto1Base64: await _aBase64(_foto1Path),
        foto2Base64: await _aBase64(_foto2Path),
      );

      final Cliente cliente;
      if (_esEdicion) {
        cliente = await estado.actualizarCliente(widget.cliente!.idCliente, datos);
      } else {
        cliente = await estado.crearCliente(datos);
      }

      if (!mounted) return;

      // Igual que el web: con el toggle "Crear crédito después de guardar"
      // activo (solo al crear) se va directo a la pantalla de crear crédito.
      if (!_esEdicion && _crearCredito) {
        await Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => CrearCreditoScreen(idCliente: cliente.idCliente),
          ),
        );
        if (!mounted) return;
      }

      Navigator.of(context).pop(true);
    } on ApiException catch (error) {
      if (!mounted) return;
      setState(() => _guardando = false);
      _aviso(error.esDeRed
          ? 'Necesitas conexión para guardar el cliente.'
          : error.message);
    } catch (_) {
      if (!mounted) return;
      setState(() => _guardando = false);
      _aviso('No se pudo guardar el cliente. Inténtalo de nuevo.');
    }
  }

  void _aviso(String mensaje) {
    ScaffoldMessenger.of(context).showSnackBar(SnackBar(content: Text(mensaje)));
  }

  @override
  Widget build(BuildContext context) {
    final c = AppColors.of(context);
    final estado = AppScope.of(context);
    final tipos = estado.catalogo.tiposDocumento;

    return Scaffold(
      appBar: AppBar(
        title: Text(_esEdicion ? 'Editar Cliente' : 'Crear Cliente'),
        actions: const [
          ChipRuta(),
          SizedBox(width: 4),
          BotonSync(),
          BotonModoOscuro(),
        ],
      ),
      drawer: const MenuLateral(activo: 'clientes'),
      backgroundColor: c.fondo,
      body: Form(
        key: _formKey,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(12, 12, 12, 28),
          children: [
            _seccion('Información Personal', [
              Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  SizedBox(
                    width: 118,
                    child: DropdownButtonFormField<int>(
                      initialValue: _idTipoDocumento,
                      isDense: true,
                      decoration: const InputDecoration(labelText: '*Tipo', isDense: true),
                      items: [
                        for (final tipo in tipos)
                          DropdownMenuItem<int>(
                            value: tipo.id,
                            child: Text(tipo.nombre, overflow: TextOverflow.ellipsis),
                          ),
                      ],
                      onChanged: (valor) => setState(() => _idTipoDocumento = valor),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: TextFormField(
                      controller: _documento,
                      keyboardType: TextInputType.number,
                      decoration: const InputDecoration(
                        labelText: '*No. de Documento',
                        isDense: true,
                      ),
                      validator: (v) =>
                          (v == null || v.trim().isEmpty) ? 'Ingresa el documento' : null,
                    ),
                  ),
                ],
              ),
              TextFormField(
                controller: _nombre,
                textCapitalization: TextCapitalization.words,
                decoration: const InputDecoration(labelText: '*Nombre', isDense: true),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Ingresa el nombre' : null,
              ),
              TextFormField(
                controller: _apellido,
                textCapitalization: TextCapitalization.words,
                decoration: const InputDecoration(labelText: '*Apellido', isDense: true),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Ingresa el apellido' : null,
              ),
              _fotoVista(1),
              _fotoVista(2),
            ]),
            const SizedBox(height: 12),
            _seccion('Información de Contacto', [
              TextFormField(
                controller: _celular,
                keyboardType: TextInputType.phone,
                // Igual que el formulario web: el celular es opcional (solo
                // Tipo de documento, Documento, Nombre, Apellido y Direccion
                // son obligatorios).
                decoration: const InputDecoration(labelText: 'Celular', isDense: true),
              ),
              TextFormField(
                controller: _telefono,
                keyboardType: TextInputType.phone,
                decoration: const InputDecoration(labelText: 'Teléfono', isDense: true),
              ),
              TextFormField(
                controller: _direccion,
                textCapitalization: TextCapitalization.sentences,
                decoration: const InputDecoration(labelText: '*Dirección', isDense: true),
                validator: (v) => (v == null || v.trim().isEmpty) ? 'Ingresa la dirección' : null,
              ),
              TextFormField(
                controller: _direccion2,
                textCapitalization: TextCapitalization.sentences,
                decoration: const InputDecoration(labelText: 'Dirección 2', isDense: true),
              ),
            ]),
            const SizedBox(height: 12),
            _seccion('Información Adicional', [
              TextFormField(
                controller: _ciudad,
                textCapitalization: TextCapitalization.words,
                decoration: const InputDecoration(labelText: 'Ciudad', isDense: true),
              ),
              TextFormField(
                controller: _referencias,
                textCapitalization: TextCapitalization.words,
                decoration: const InputDecoration(labelText: 'Nombre Negocio', isDense: true),
              ),
              SwitchListTile(
                contentPadding: EdgeInsets.zero,
                value: _activo,
                activeThumbColor: c.azul,
                onChanged: (valor) => setState(() => _activo = valor),
                title: const Text('Cliente Activo'),
              ),
              if (!_esEdicion)
                SwitchListTile(
                  contentPadding: EdgeInsets.zero,
                  value: _crearCredito,
                  activeThumbColor: c.azul,
                  onChanged: (valor) => setState(() => _crearCredito = valor),
                  title: const Text('Crear crédito después de guardar'),
                ),
            ]),
            const SizedBox(height: 20),
            FilledButton(
              onPressed: _guardando ? null : _guardar,
              child: _guardando
                  ? const SizedBox(
                      width: 20,
                      height: 20,
                      child: CircularProgressIndicator(strokeWidth: 2, color: Colors.white),
                    )
                  : Text(_esEdicion ? 'Guardar Cambios' : 'Crear Cliente'),
            ),
          ],
        ),
      ),
    );
  }

  /// Tarjeta con el titulo de la seccion y sus campos separados.
  Widget _seccion(String titulo, List<Widget> hijos) {
    final c = AppColors.of(context);
    return Container(
      decoration: BoxDecoration(
        color: c.tarjeta,
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: c.borde),
      ),
      padding: const EdgeInsets.fromLTRB(14, 12, 14, 16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(
            titulo,
            style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15, color: c.texto),
          ),
          const SizedBox(height: 12),
          for (final hijo in hijos) ...[hijo, const SizedBox(height: 12)],
        ],
      ),
    );
  }

  /// Miniatura de la foto (1 = documento, 2 = adicional), o el aviso para
  /// tomarla si aun no existe.
  Widget _fotoVista(int numero) {
    final c = AppColors.of(context);
    final nueva = numero == 1 ? _foto1Path : _foto2Path;
    final url = numero == 1 ? widget.cliente?.foto1Url : widget.cliente?.foto2Url;

    Widget contenido;
    if (nueva != null) {
      contenido = Image.file(File(nueva), width: 56, height: 56, fit: BoxFit.cover);
    } else if (url != null && url.trim().isNotEmpty) {
      contenido = Image.network(
        url,
        width: 56,
        height: 56,
        fit: BoxFit.cover,
        errorBuilder: (_, _, _) => Icon(Icons.broken_image_outlined, color: c.labelTenue),
      );
    } else {
      contenido = Icon(Icons.image_outlined, color: c.labelTenue);
    }

    return Row(
      children: [
        InkWell(
          onTap: () => _tomarFoto(numero == 1),
          borderRadius: BorderRadius.circular(10),
          child: Container(
            width: 56,
            height: 56,
            decoration: BoxDecoration(
              color: c.tarjetaSuave,
              borderRadius: BorderRadius.circular(10),
              border: Border.all(color: c.borde),
            ),
            clipBehavior: Clip.antiAlias,
            child: contenido,
          ),
        ),
        const SizedBox(width: 12),
        Expanded(
          child: Text(
            numero == 1
                ? 'Foto 1 del cliente (opcional)'
                : 'Foto 2 del cliente (opcional)',
            style: TextStyle(color: c.label, fontSize: 13),
          ),
        ),
        if (nueva != null)
          IconButton(
            tooltip: 'Quitar',
            icon: const Icon(Icons.close, size: 18),
            onPressed: () => setState(() {
              if (numero == 1) {
                _foto1Path = null;
              } else {
                _foto2Path = null;
              }
            }),
          ),
      ],
    );
  }
}
