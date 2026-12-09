import os
from sqlalchemy import inspect, text
from sqlalchemy.ext.asyncio import AsyncSession, async_sessionmaker, create_async_engine
from sqlalchemy.orm import declarative_base

# Dùng SQLite (driver bất đồng bộ aiosqlite) để chạy ngay không cần cài DB server.
# Khi nhóm sẵn sàng, đổi sang PostgreSQL, VD:
# DATABASE_URL = "postgresql+asyncpg://user:password@localhost:5432/petprofile_db"
DATABASE_URL = os.environ.get("PET_DB_URL", "sqlite+aiosqlite:///./petprofile.db")  # Docker đặt PET_DB_URL tới thư mục /data

engine = create_async_engine(DATABASE_URL)
SessionLocal = async_sessionmaker(bind=engine, expire_on_commit=False, autoflush=False)
Base = declarative_base()


async def get_db():
    """Dependency cấp 1 AsyncSession cho mỗi request, tự đóng khi xong."""
    async with SessionLocal() as db:
        yield db


def _migrate_sync(sync_conn):
    """CSDL cũ thiếu cột nào so với models.py thì tự ALTER TABLE thêm cột đó (không mất dữ liệu).
    Sau này thêm cột mới vào models.py là đủ, không cần sửa danh sách ở đây."""
    inspector = inspect(sync_conn)
    for table in Base.metadata.sorted_tables:
        if table.name not in inspector.get_table_names():
            continue
        existing = {c["name"] for c in inspector.get_columns(table.name)}
        for col in table.columns:
            if col.name not in existing:
                sql_type = col.type.compile(dialect=sync_conn.dialect)
                sync_conn.execute(text(f"ALTER TABLE {table.name} ADD COLUMN {col.name} {sql_type}"))


async def init_db():
    """Tạo bảng và migrate CSDL cũ (thêm các cột hồ sơ chi tiết) mà không mất dữ liệu."""
    async with engine.begin() as conn:
        await conn.run_sync(Base.metadata.create_all)
        await conn.run_sync(_migrate_sync)