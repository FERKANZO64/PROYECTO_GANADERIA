-- =====================================================
-- GANADERÍA EL ROSARIO - Esquema completo de la base de datos
-- Se ejecuta automáticamente solo cuando ./db_data está vacío (instalación nueva).
-- =====================================================
SET NAMES utf8mb4;
USE ganaderia_rosario;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS venta_detalle, ventas, tratamientos, historial_medico, historial_dietas,
    fase_dieta, dieta_ingrediente, dietas, ingredientes, medicamentos, pedidos_stock,
    solicitudes_stock, animales_rechazados, animales, grupos_engorda, corrales, lotes,
    enfermedades, ganaderos, compradores, info_archivos, bitacora, usuarios;
SET FOREIGN_KEY_CHECKS = 1;

-- -----------------------------------------------------
-- USUARIOS (contraseñas guardadas con password_hash)
-- -----------------------------------------------------
CREATE TABLE usuarios (
    id_usuario INT PRIMARY KEY AUTO_INCREMENT,
    usuario VARCHAR(50) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    modulo VARCHAR(50) NOT NULL,
    nombre VARCHAR(100),
    permisos VARCHAR(255)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ganaderos (
    id_ganadero INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    region ENUM('norte','sur','este','oeste','centro') NOT NULL,
    id_region VARCHAR(10) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE compradores (
    id_comprador INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(150) NOT NULL,
    telefono VARCHAR(20),
    direccion VARCHAR(255),
    tipo ENUM('proveedor','comprador','ambos') DEFAULT 'comprador',
    activo TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE corrales (
    id_corral INT PRIMARY KEY AUTO_INCREMENT,
    tipo VARCHAR(50) NOT NULL,
    capacidad_maxima INT,
    capacidad_actual INT DEFAULT 0,
    estado ENUM('lleno','vacio','disponible') DEFAULT 'disponible',
    sexo_corral ENUM('Macho','Hembra','Mixto')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE lotes (
    id_lote INT PRIMARY KEY AUTO_INCREMENT,
    nombre_archivo VARCHAR(255),
    nombre_ganadero VARCHAR(150),
    origen VARCHAR(150),
    total_animales INT DEFAULT 0,
    recibidos INT DEFAULT 0,
    rechazados INT DEFAULT 0,
    pendientes INT DEFAULT 0,
    fecha_carga DATETIME DEFAULT CURRENT_TIMESTAMP,
    cargado_por VARCHAR(50),
    estado ENUM('pendiente','completado','parcial') DEFAULT 'pendiente'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE grupos_engorda (
    id_grupo INT PRIMARY KEY AUTO_INCREMENT,
    id_corral INT,
    sexo ENUM('Macho','Hembra') NOT NULL,
    fase ENUM('inicio','desarrollo','engorda') NOT NULL,
    fecha_creacion DATE NOT NULL,
    peso_promedio_ingreso DECIMAL(10,2) DEFAULT 0,
    estado ENUM('activo','en_venta','vendido') DEFAULT 'activo'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- estado: venta_directa | enfermeria | curado | engorda | apartado (venta pendiente) | vendido
CREATE TABLE animales (
    id_unico VARCHAR(10) PRIMARY KEY,
    tipo ENUM('becerro','becerra','toro','vaca','torete','vaquilla','novillo') NOT NULL,
    sexo ENUM('Macho','Hembra') NOT NULL,
    raza VARCHAR(50),
    peso DECIMAL(10,2) NOT NULL,
    edad_meses INT NOT NULL,
    id_ganadero INT,
    estado VARCHAR(50) NOT NULL DEFAULT 'venta_directa',
    vivo TINYINT(1) DEFAULT 1,
    fecha_ingreso DATE NOT NULL,
    fecha_venta DATE,
    costo_compra DECIMAL(10,2) DEFAULT 0,
    costo_medicina DECIMAL(10,2) DEFAULT 0,
    costo_comida DECIMAL(10,2) DEFAULT 0,
    id_corral INT,
    precio_kg_compra DECIMAL(10,2) DEFAULT 0,
    fase_engorda ENUM('inicio','desarrollo','engorda'),
    fecha_engorda DATE,
    origen_estado VARCHAR(50),
    id_lote INT,
    verificado TINYINT(1) DEFAULT 0,
    castrado TINYINT(1) DEFAULT 0,
    observaciones TEXT,
    origen VARCHAR(150),
    destino VARCHAR(150),
    fecha_ultimo_peso DATE,
    sexo_corral ENUM('Macho','Hembra','Mixto'),
    id_grupo INT,
    FOREIGN KEY (id_ganadero) REFERENCES ganaderos(id_ganadero),
    FOREIGN KEY (id_corral) REFERENCES corrales(id_corral)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE animales_rechazados (
    id_rechazo INT PRIMARY KEY AUTO_INCREMENT,
    id_lote INT,
    id_unico VARCHAR(10),
    tipo VARCHAR(50),
    peso DECIMAL(10,2),
    motivo VARCHAR(100),
    observacion TEXT,
    fecha DATETIME DEFAULT CURRENT_TIMESTAMP,
    id_ganadero INT,
    FOREIGN KEY (id_lote) REFERENCES lotes(id_lote)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE enfermedades (
    id_enfermedad INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE historial_medico (
    id_historial INT PRIMARY KEY AUTO_INCREMENT,
    id_animal VARCHAR(10),
    id_enfermedad INT,
    descripcion TEXT,
    fecha DATE,
    estado ENUM('enfermo','curado') DEFAULT 'enfermo',
    fecha_curado DATE,
    FOREIGN KEY (id_animal) REFERENCES animales(id_unico),
    FOREIGN KEY (id_enfermedad) REFERENCES enfermedades(id_enfermedad)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE medicamentos (
    id_medicamento INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    tipo ENUM('medicina','vacuna') NOT NULL,
    precio DECIMAL(10,2) NOT NULL,
    stock INT DEFAULT 0,
    stock_minimo INT DEFAULT 50
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE tratamientos (
    id_tratamiento INT PRIMARY KEY AUTO_INCREMENT,
    id_animal VARCHAR(10),
    id_medicamento INT,
    cantidad DECIMAL(10,2),
    costo DECIMAL(10,2),
    fecha DATE,
    FOREIGN KEY (id_animal) REFERENCES animales(id_unico),
    FOREIGN KEY (id_medicamento) REFERENCES medicamentos(id_medicamento)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ventas (
    id_venta INT PRIMARY KEY AUTO_INCREMENT,
    fecha DATE,
    tipo ENUM('pie','canal') NOT NULL,
    descuento DECIMAL(5,2) DEFAULT 0,
    total_venta DECIMAL(12,2) DEFAULT 0,
    total_costo DECIMAL(12,2) DEFAULT 0,
    ganancia DECIMAL(12,2) DEFAULT 0,
    validada TINYINT(1) DEFAULT 0,
    id_comprador VARCHAR(100),
    destino VARCHAR(150),
    estado ENUM('pendiente','completada','cancelada') DEFAULT 'pendiente',
    id_comprador_cliente INT,
    fecha_limite_pendiente DATE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE venta_detalle (
    id_detalle INT PRIMARY KEY AUTO_INCREMENT,
    id_venta INT,
    id_animal VARCHAR(10),
    peso DECIMAL(10,2),
    raza VARCHAR(50),
    edad_meses INT,
    vino_de_enfermeria TINYINT(1) DEFAULT 0,
    precio DECIMAL(10,2),
    costo_total DECIMAL(10,2),
    pendiente TINYINT(1) DEFAULT 0,
    precio_original DECIMAL(10,2) DEFAULT 0,
    FOREIGN KEY (id_venta) REFERENCES ventas(id_venta),
    FOREIGN KEY (id_animal) REFERENCES animales(id_unico)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ingredientes (
    id_ingrediente INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    stock DECIMAL(10,2) DEFAULT 0,
    stock_minimo DECIMAL(10,2) DEFAULT 500,
    precio DECIMAL(10,2)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Compras de stock (se registran al validar una solicitud en Administración > Alertas)
CREATE TABLE pedidos_stock (
    id_pedido INT PRIMARY KEY AUTO_INCREMENT,
    tipo ENUM('ingrediente','medicamento') NOT NULL,
    id_item INT NOT NULL,
    cantidad DECIMAL(10,2),
    costo DECIMAL(10,2),
    fecha DATE,
    validado TINYINT(1) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE solicitudes_stock (
    id_solicitud INT PRIMARY KEY AUTO_INCREMENT,
    area_solicitante VARCHAR(50) NOT NULL,
    id_item INT NOT NULL,
    tipo_item ENUM('ingrediente','medicamento') NOT NULL,
    cantidad_solicitada DECIMAL(10,2) NOT NULL,
    cantidad_original DECIMAL(10,2) NOT NULL,
    estado ENUM('pendiente','validada','rechazada') DEFAULT 'pendiente',
    motivo_rechazo TEXT,
    fecha_solicitud DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_resolucion DATETIME,
    resuelto_por VARCHAR(50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE dietas (
    id_dieta INT PRIMARY KEY AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    total_kg DECIMAL(10,2) NOT NULL,
    creada_por VARCHAR(50)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE dieta_ingrediente (
    id_dieta INT,
    id_ingrediente INT,
    porcentaje DECIMAL(5,2),
    PRIMARY KEY (id_dieta, id_ingrediente),
    FOREIGN KEY (id_dieta) REFERENCES dietas(id_dieta),
    FOREIGN KEY (id_ingrediente) REFERENCES ingredientes(id_ingrediente)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE fase_dieta (
    id_fase INT PRIMARY KEY AUTO_INCREMENT,
    fase ENUM('inicio','desarrollo','engorda') NOT NULL UNIQUE,
    id_dieta INT,
    FOREIGN KEY (id_dieta) REFERENCES dietas(id_dieta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE historial_dietas (
    id_historial INT PRIMARY KEY AUTO_INCREMENT,
    id_dieta INT,
    modificacion TEXT,
    fecha DATE,
    usuario VARCHAR(50),
    FOREIGN KEY (id_dieta) REFERENCES dietas(id_dieta)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE info_archivos (
    id_archivo INT PRIMARY KEY AUTO_INCREMENT,
    categoria ENUM('capacitacion','tecnico','videos') NOT NULL,
    titulo VARCHAR(150) NOT NULL,
    contenido TEXT,
    link_video VARCHAR(255),
    archivo_adjunto VARCHAR(255),
    fecha_creacion DATETIME DEFAULT CURRENT_TIMESTAMP,
    fecha_modificacion DATETIME
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bitacora (
    id_bitacora INT PRIMARY KEY AUTO_INCREMENT,
    usuario VARCHAR(50),
    accion VARCHAR(100),
    detalle TEXT,
    fecha DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- DATOS INICIALES
-- =====================================================

-- Contraseñas (hash bcrypt): admin123, registro123, vet123, venta123, almacen123, dietas123, engorda123
INSERT INTO usuarios (usuario, password, modulo, nombre) VALUES
('admin',    '$2y$10$oggaFajJAbrLDte5hd6r/eJaf8O2L1YmWGQH0cCPRjogJ0bbUyx9G', 'administracion', 'Administrador General'),
('registro', '$2y$10$/FbekN.zNn48DiD8nm/oCukYHjOZGbj/j/kVHYoi7590JkSv8Dgbq', 'registro',       'Encargado de Registro'),
('vet',      '$2y$10$HX24QvHjTm2mj/05wI/Em.xBvFwt/RAsgPfNYhtEo6X8ag9DIBPwq', 'veterinario',    'Veterinario'),
('venta',    '$2y$10$5UJ.TrRiOFgLg73hMonEye9XWoWIHPtXuQ7klpLpSi/NgXGkVqYvO', 'venta',          'Encargado de Venta'),
('almacen',  '$2y$10$2..UFal3vAX.K.NUXJ2ACeyuGf3VmM64.SdCXuKgjc2olyOSbdNCa', 'almacen',        'Encargado de Almacén'),
('dietas',   '$2y$10$mE/TWOZK0N5C.FgdNZbMzek1Vx/iedxIu0PJbK3w/2k3QhEsTv6Zu', 'dietas',         'Encargado de Dietas'),
('engorda',  '$2y$10$qly4x4h2kNrSWDcjyaT2DuvxUbQCl8i0tiH.1A4nXe9grfzqD/JMa', 'engorda',        'Encargado de Engorda');

INSERT INTO ganaderos (nombre, region, id_region) VALUES
('Ganadero del Norte',  'norte',  '01'),
('Ganadero del Sur',    'sur',    '02'),
('Ganadero del Este',   'este',   '03'),
('Ganadero del Oeste',  'oeste',  '04'),
('Ganadero del Centro', 'centro', '05');

INSERT INTO compradores (nombre, tipo, activo) VALUES
('Ganadero del Norte',  'ambos', 1),
('Ganadero del Sur',    'ambos', 1),
('Ganadero del Este',   'ambos', 1),
('Ganadero del Oeste',  'ambos', 1),
('Ganadero del Centro', 'ambos', 1);

-- Corrales: 1-4 venta directa, 5 y 21-30 venta normal, 6-20 engorda (inicio / desarrollo / final)
INSERT INTO corrales (id_corral, tipo, capacidad_maxima, capacidad_actual, sexo_corral) VALUES
(1,'venta_directa',600,0,NULL),(2,'venta_directa',600,0,NULL),(3,'venta_directa',600,0,NULL),(4,'venta_directa',600,0,NULL),
(5,'venta_normal',600,0,NULL),
(6,'engorda_inicio_1',600,0,'Macho'),(7,'engorda_inicio_2',600,0,'Macho'),(8,'engorda_inicio_3',600,0,'Hembra'),(9,'engorda_inicio_4',600,0,'Hembra'),(10,'engorda_inicio_5',600,0,'Mixto'),
(11,'engorda_desarrollo_1',600,0,'Macho'),(12,'engorda_desarrollo_2',600,0,'Macho'),(13,'engorda_desarrollo_3',600,0,'Hembra'),(14,'engorda_desarrollo_4',600,0,'Hembra'),(15,'engorda_desarrollo_5',600,0,'Mixto'),
(16,'engorda_final_1',600,0,'Macho'),(17,'engorda_final_2',600,0,'Macho'),(18,'engorda_final_3',600,0,'Hembra'),(19,'engorda_final_4',600,0,'Hembra'),(20,'engorda_final_5',600,0,'Mixto'),
(21,'venta_normal',600,0,NULL),(22,'venta_normal',600,0,NULL),(23,'venta_normal',600,0,NULL),(24,'venta_normal',600,0,NULL),(25,'venta_normal',600,0,NULL),
(26,'venta_normal',600,0,NULL),(27,'venta_normal',600,0,NULL),(28,'venta_normal',600,0,NULL),(29,'venta_normal',600,0,NULL),(30,'venta_normal',600,0,NULL);

INSERT INTO enfermedades (nombre) VALUES
('Diarrea con sangre'),('Golpes'),('Desnutrición'),('Fiebre'),
('Neumonía'),('Parásitos'),('Heridas'),('Cojera'),
('Deshidratación'),('Anemia'),('Otra');

-- 'Vacuna Básica' y 'Desparasitante Básico' se aplican automáticamente al registrar un animal
INSERT INTO medicamentos (nombre, tipo, precio, stock, stock_minimo) VALUES
('Antibiótico X',         'medicina', 250.00, 50,  50),
('Vacuna Y',              'vacuna',   180.00, 30,  50),
('Vitamina Z',            'medicina', 120.00, 0,   50),
('Desparasitante W',      'medicina', 90.00,  40,  50),
('Implante A',            'medicina', 300.00, 20,  50),
('Vacuna Básica',         'vacuna',   80.00,  500, 100),
('Desparasitante Básico', 'medicina', 50.00,  500, 100);

INSERT INTO ingredientes (nombre, stock, stock_minimo, precio) VALUES
('Maíz rolado',      1000, 500, 8.50),
('Sorgo molido',     800,  500, 7.20),
('Maíz molido',      900,  500, 8.00),
('Pasta soya',       500,  500, 12.00),
('Salvado de trigo', 600,  500, 6.00),
('Alfalfa',          700,  500, 5.50),
('Minerales',        200,  100, 15.00),
('Maleza',           400,  200, 3.00),
('Urea',             150,  100, 10.00);
